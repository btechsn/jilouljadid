<?php

declare(strict_types=1);

namespace Modules\Core\Payments;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Core\Contracts\PaymentGateway;
use Modules\Core\Data\PaymentData;
use Modules\Core\Models\User;

/**
 * PayTech (paytech.sn) : agrégateur Wave / Orange Money / Free Money / carte.
 * La confirmation arrive par l’IPN (PaymentWebhookController::paytech).
 */
class PaytechPaymentGateway implements PaymentGateway
{
    private const TARGETS = [
        'wave' => 'Wave',
        'orange_money' => 'Orange Money',
    ];

    public static function configured(): bool
    {
        return (string) config('services.paytech.api_key') !== ''
            && (string) config('services.paytech.api_secret') !== '';
    }

    public function initiate(PaymentData $payment): array
    {
        if (! self::configured() || ! $payment->id) {
            return ['ok' => false, 'error' => 'paytech_not_configured'];
        }

        $target = self::TARGETS[$payment->method->value] ?? null;
        $label = (string) ($payment->metadata['label'] ?? 'Paiement Jiloul Jadid');

        $response = Http::withHeaders($this->headers())
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->post($this->url('/payment/request-payment'), array_filter([
                'item_name' => $label,
                'item_price' => $payment->amount_minor,
                'currency' => $payment->currency,
                'ref_command' => $payment->id,
                'command_name' => $label,
                'env' => $this->env(),
                'ipn_url' => config('services.paytech.ipn_url'),
                'success_url' => $payment->metadata['success_url'] ?? config('services.paytech.success_url'),
                'cancel_url' => $payment->metadata['cancel_url'] ?? config('services.paytech.cancel_url'),
                'custom_field' => json_encode(['payment_id' => $payment->id]),
                'target_payment' => $target,
            ], fn ($value): bool => $value !== null && $value !== ''));

        $body = $response->json() ?? [];
        $redirect = (string) ($body['redirect_url'] ?? $body['redirectUrl'] ?? '');
        if (! $response->successful() || (int) ($body['success'] ?? 0) !== 1 || $redirect === '') {
            Log::warning('PayTech a refusé la demande de paiement', [
                'status' => $response->status(),
                'payment_id' => $payment->id,
                'message' => $body['message'] ?? $body['error'] ?? null,
            ]);

            return ['ok' => false, 'error' => 'paytech_http_'.$response->status(), 'raw' => $body];
        }

        return [
            'ok' => true,
            'transaction_id' => $body['token'] ?? null,
            'checkout_url' => $target ? $this->withAutofill($redirect, $target, $payment->user_id) : $redirect,
            'raw' => $body,
        ];
    }

    public function verify(string $transactionId): array
    {
        if (! self::configured() || $transactionId === '') {
            return ['status' => 'unknown'];
        }

        $response = Http::withHeaders($this->headers())
            ->acceptJson()
            ->timeout(20)
            ->get($this->url('/payment/get-status'), ['token_payment' => $transactionId]);

        if (! $response->successful()) {
            return ['status' => 'unknown', 'raw' => $response->json()];
        }

        $body = $response->json() ?? [];
        $state = strtolower((string) (data_get($body, 'payment.state') ?? data_get($body, 'state') ?? data_get($body, 'status') ?? ''));

        return [
            'status' => in_array($state, ['completed', 'complete', 'success', 'sale_complete', 'paid'], true) ? 'completed' : 'pending',
            'transaction_id' => $transactionId,
            'raw' => $body,
        ];
    }

    public function cancel(string $transactionId): bool
    {
        return false;
    }

    public function refund(string $transactionId, ?int $amount = null): bool
    {
        return false;
    }

    public function getName(): string
    {
        return 'paytech';
    }

    /**
     * IPN authentique : HMAC-SHA256 (prioritaire) ou empreintes SHA-256 des clés.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function validIpn(array $payload): bool
    {
        $key = (string) config('services.paytech.api_key');
        $secret = (string) config('services.paytech.api_secret');
        if ($key === '' || $secret === '') {
            return false;
        }

        $hmac = (string) ($payload['hmac_compute'] ?? '');
        if ($hmac !== '') {
            $amount = (string) (($payload['final_item_price'] ?? '') !== '' ? $payload['final_item_price'] : ($payload['item_price'] ?? ''));
            $expected = hash_hmac('sha256', $amount.'|'.($payload['ref_command'] ?? '').'|'.$key, $secret);

            return hash_equals($expected, $hmac);
        }

        return hash_equals(hash('sha256', $key), (string) ($payload['api_key_sha256'] ?? ''))
            && hash_equals(hash('sha256', $secret), (string) ($payload['api_secret_sha256'] ?? ''));
    }

    public function env(): string
    {
        return config('services.paytech.env') === 'test' ? 'test' : 'prod';
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'API_KEY' => (string) config('services.paytech.api_key'),
            'API_SECRET' => (string) config('services.paytech.api_secret'),
        ];
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.paytech.base_url'), '/').$path;
    }

    /**
     * Pré-remplit le checkout pour ouvrir directement l’opérateur choisi.
     */
    private function withAutofill(string $redirect, string $target, ?string $userId): string
    {
        $user = $userId ? User::query()->find($userId) : null;
        $query = ['tp' => $target];

        $phone = preg_replace('/\D+/', '', (string) $user?->phone);
        if ($phone !== '') {
            $query['pn'] = '+'.$phone;
            $query['nn'] = str_starts_with($phone, '221') ? substr($phone, 3) : $phone;
        }
        $name = trim((string) $user?->first_name.' '.(string) $user?->last_name);
        if ($name !== '') {
            $query['fn'] = $name;
        }

        return $redirect.(str_contains($redirect, '?') ? '&' : '?').http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
