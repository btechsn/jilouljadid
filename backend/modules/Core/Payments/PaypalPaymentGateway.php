<?php

declare(strict_types=1);

namespace Modules\Core\Payments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Core\Contracts\PaymentGateway;
use Modules\Core\Data\PaymentData;
use Modules\Core\Enums\PaymentStatus;
use Modules\Core\Models\Payment;

/**
 * PayPal Orders v2 : création de commande, approbation chez PayPal, puis capture
 * (au retour du payeur ou via le webhook CHECKOUT.ORDER.APPROVED).
 */
class PaypalPaymentGateway implements PaymentGateway
{
    public static function configured(): bool
    {
        return (string) config('services.paypal.client_id') !== ''
            && (string) config('services.paypal.client_secret') !== '';
    }

    public static function baseUrl(): string
    {
        return config('services.paypal.mode') === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }

    /** Montant PayPal (devise de règlement) correspondant à un montant en XOF. */
    public static function settlementAmount(int $amountXof): string
    {
        $rate = (float) config('services.paypal.xof_per_unit', 655.957);

        return number_format(max(0.01, round($amountXof / $rate, 2)), 2, '.', '');
    }

    public static function settlementCurrency(): string
    {
        return (string) config('services.paypal.currency', 'EUR');
    }

    public function initiate(PaymentData $payment): array
    {
        if (! self::configured() || ! $payment->id) {
            return ['ok' => false, 'error' => 'paypal_not_configured'];
        }

        try {
            return $this->createOrder($payment);
        } catch (\Throwable $exception) {
            Log::warning('PayPal indisponible', ['error' => $exception->getMessage()]);

            return ['ok' => false, 'error' => 'paypal_unavailable'];
        }
    }

    private function createOrder(PaymentData $payment): array
    {
        $value = self::settlementAmount($payment->amount_minor);
        $response = $this->client()
            ->withHeaders(['PayPal-Request-Id' => 'jj-'.$payment->id])
            ->post(self::baseUrl().'/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $payment->id,
                    'custom_id' => $payment->id,
                    'description' => mb_substr((string) ($payment->metadata['label'] ?? 'Jiloul Jadid'), 0, 127),
                    'amount' => ['currency_code' => self::settlementCurrency(), 'value' => $value],
                ]],
                'payment_source' => [
                    'paypal' => [
                        'experience_context' => [
                            'brand_name' => 'Jiloul Jadid',
                            'shipping_preference' => 'NO_SHIPPING',
                            'user_action' => 'PAY_NOW',
                            'locale' => self::paypalLocale((string) ($payment->metadata['locale'] ?? 'fr')),
                            'return_url' => self::returnUrl($payment->id),
                            'cancel_url' => $payment->metadata['cancel_url'] ?? rtrim((string) config('app.frontend_url', config('app.url')), '/'),
                        ],
                    ],
                ],
            ]);

        if (! $response->successful()) {
            Log::warning('PayPal a refusé la commande', ['status' => $response->status(), 'issue' => data_get($response->json(), 'details.0.issue')]);

            return ['ok' => false, 'error' => 'paypal_http_'.$response->status(), 'raw' => $response->json()];
        }

        $body = $response->json() ?? [];
        $approve = collect($body['links'] ?? [])->first(fn (array $link): bool => in_array($link['rel'] ?? '', ['payer-action', 'approve'], true));

        return [
            'ok' => $approve !== null,
            'error' => $approve ? null : 'paypal_no_approve_link',
            'transaction_id' => $body['id'] ?? null,
            'checkout_url' => $approve['href'] ?? null,
            'raw' => ['id' => $body['id'] ?? null, 'status' => $body['status'] ?? null, 'amount' => $value, 'currency' => self::settlementCurrency()],
        ];
    }

    /**
     * Capture une commande approuvée. Renvoie le statut, l’ID de capture et le montant réglé.
     *
     * @return array{status: string, transaction_id?: string, capture_id?: string|null, amount?: string|null, currency?: string|null, raw?: array}
     */
    public function capture(string $orderId): array
    {
        if (! self::configured() || $orderId === '') {
            return ['status' => 'unknown'];
        }

        $response = $this->client()
            ->withHeaders(['PayPal-Request-Id' => 'jj-capture-'.$orderId])
            ->withBody('{}', 'application/json')
            ->post(self::baseUrl().'/v2/checkout/orders/'.$orderId.'/capture');

        $issue = (string) data_get($response->json(), 'details.0.issue', '');
        if (! $response->successful() && $issue === 'ORDER_ALREADY_CAPTURED') {
            return $this->verify($orderId);
        }
        if (! $response->successful()) {
            Log::warning('Capture PayPal refusée', ['status' => $response->status(), 'issue' => $issue]);

            return ['status' => $issue === 'INSTRUMENT_DECLINED' ? 'declined' : 'failed', 'raw' => ['issue' => $issue]];
        }

        return self::summarize($response->json() ?? [], $orderId);
    }

    public function verify(string $transactionId): array
    {
        if (! self::configured() || $transactionId === '') {
            return ['status' => 'unknown'];
        }

        $response = $this->client()->get(self::baseUrl().'/v2/checkout/orders/'.$transactionId);
        if (! $response->successful()) {
            return ['status' => 'unknown'];
        }

        return self::summarize($response->json() ?? [], $transactionId);
    }

    public function cancel(string $transactionId): bool
    {
        return false;
    }

    public function refund(string $transactionId, ?int $amount = null): bool
    {
        $order = $this->verify($transactionId);
        $captureId = $order['capture_id'] ?? null;
        if (! $captureId) {
            return false;
        }

        $payload = $amount
            ? ['amount' => ['currency_code' => self::settlementCurrency(), 'value' => self::settlementAmount($amount)]]
            : [];
        $response = $this->client()
            ->withBody($payload === [] ? '{}' : json_encode($payload), 'application/json')
            ->post(self::baseUrl().'/v2/payments/captures/'.$captureId.'/refund');

        if (! $response->successful()) {
            Log::warning('Remboursement PayPal refusé', ['status' => $response->status()]);

            return false;
        }

        Payment::query()->where('gateway_transaction_id', $transactionId)->first()?->update([
            'status' => PaymentStatus::REFUNDED,
            'refunded_at' => now(),
            'gateway_response' => ['refund_id' => $response->json('id'), 'status' => $response->json('status')],
        ]);

        return true;
    }

    /** Vérifie la signature d’un webhook auprès de PayPal. */
    public function validWebhook(array $headers, array $event): bool
    {
        $webhookId = (string) config('services.paypal.webhook_id');
        if (! self::configured() || $webhookId === '' || $event === []) {
            return false;
        }

        $header = fn (string $name): string => (string) ($headers[strtolower($name)][0] ?? '');
        $response = $this->client()->post(self::baseUrl().'/v1/notifications/verify-webhook-signature', [
            'auth_algo' => $header('PAYPAL-AUTH-ALGO'),
            'cert_url' => $header('PAYPAL-CERT-URL'),
            'transmission_id' => $header('PAYPAL-TRANSMISSION-ID'),
            'transmission_sig' => $header('PAYPAL-TRANSMISSION-SIG'),
            'transmission_time' => $header('PAYPAL-TRANSMISSION-TIME'),
            'webhook_id' => $webhookId,
            'webhook_event' => $event,
        ]);

        return $response->successful() && $response->json('verification_status') === 'SUCCESS';
    }

    public function getName(): string
    {
        return 'paypal';
    }

    public static function returnUrl(string $paymentId): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/payments/paypal/return?payment='.$paymentId;
    }

    private static function summarize(array $order, string $orderId): array
    {
        $capture = data_get($order, 'purchase_units.0.payments.captures.0');
        $captured = ($order['status'] ?? '') === 'COMPLETED' && ($capture['status'] ?? '') === 'COMPLETED';

        return [
            'status' => $captured ? 'completed' : (($capture['status'] ?? '') === 'DECLINED' ? 'declined' : 'pending'),
            'transaction_id' => $order['id'] ?? $orderId,
            'capture_id' => $capture['id'] ?? null,
            'amount' => data_get($capture, 'amount.value'),
            'currency' => data_get($capture, 'amount.currency_code'),
            'raw' => [
                'order' => $order['id'] ?? $orderId,
                'order_status' => $order['status'] ?? null,
                'capture' => $capture['id'] ?? null,
                'capture_status' => $capture['status'] ?? null,
                'amount' => data_get($capture, 'amount.value'),
                'currency' => data_get($capture, 'amount.currency_code'),
            ],
        ];
    }

    private static function paypalLocale(string $locale): string
    {
        return match ($locale) {
            'en' => 'en-US',
            'ar' => 'ar-EG',
            default => 'fr-FR',
        };
    }

    private function client(): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->asJson()->timeout(20);
    }

    private function accessToken(): string
    {
        $clientId = (string) config('services.paypal.client_id');
        $key = 'paypal_token_'.config('services.paypal.mode').'_'.substr(hash('sha256', $clientId), 0, 16);

        return (string) Cache::remember($key, now()->addMinutes(30), function () use ($clientId): string {
            $response = Http::asForm()
                ->withBasicAuth($clientId, (string) config('services.paypal.client_secret'))
                ->acceptJson()
                ->timeout(20)
                ->post(self::baseUrl().'/v1/oauth2/token', ['grant_type' => 'client_credentials']);

            if (! $response->successful()) {
                throw new \RuntimeException('Jeton PayPal refusé (HTTP '.$response->status().').');
            }

            return (string) $response->json('access_token');
        });
    }
}
