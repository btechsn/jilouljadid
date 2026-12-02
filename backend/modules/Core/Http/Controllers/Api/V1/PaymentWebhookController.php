<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Core\Enums\PaymentStatus;
use Modules\Core\Models\Payment;
use Modules\Core\Payments\PaymentGatewayManager;
use Modules\Core\Payments\PaypalPaymentGateway;
use Modules\Core\Payments\PaytechPaymentGateway;
use Modules\Core\Payments\StripePaymentGateway;
use Modules\Core\Services\PaymentSettlement;
use Modules\Core\Support\WaveSignature;
use Modules\Core\Enums\PaymentMethod;

class PaymentWebhookController extends Controller
{
    public function wave(Request $request, PaymentSettlement $settlement): JsonResponse
    {
        $secret = (string) config('services.wave.webhook_secret');
        if ($secret === '') {
            return response()->json(['message' => 'Webhook Wave non configuré'], 503);
        }

        $valid = WaveSignature::matches(
            (string) $request->header('Wave-Signature', ''),
            $request->getContent(),
            $secret,
        );
        if (!$valid) {
            return response()->json(['message' => 'Signature invalide'], 401);
        }

        $payload = $request->json()->all();
        $reference = $payload['data']['client_reference'] ?? null;
        $payment = $reference ? Payment::query()->find($reference) : null;
        if (!$payment) {
            return response()->json(['message' => 'Paiement introuvable'], 404);
        }

        $status = ($payload['data']['payment_status'] ?? '') === 'succeeded' ? 'completed' : 'pending';
        if ($status === 'completed') {
            $settlement->complete($payment, [
                'status' => 'completed',
                'transaction_id' => $payload['data']['id'] ?? $payment->gateway_transaction_id,
                'raw' => $payload,
            ]);
        }

        return response()->json(['ok' => true]);
    }

    public function paytech(Request $request, PaytechPaymentGateway $gateway, PaymentSettlement $settlement): JsonResponse
    {
        if (! PaytechPaymentGateway::configured()) {
            return response()->json(['message' => 'PayTech non configuré'], 503);
        }

        $payload = $request->all();
        if (! PaytechPaymentGateway::validIpn($payload)) {
            return response()->json(['message' => 'Signature invalide'], 401);
        }

        $payment = Payment::query()->find((string) ($payload['ref_command'] ?? ''));
        if (! $payment) {
            return response()->json(['message' => 'Paiement introuvable'], 404);
        }

        $event = (string) ($payload['type_event'] ?? '');
        $testIpn = ($payload['env'] ?? 'prod') === 'test';
        if ($testIpn && $gateway->env() === 'prod') {
            return response()->json(['message' => 'Notification de test ignorée en production'], 202);
        }

        $raw = array_diff_key($payload, array_flip(['api_key_sha256', 'api_secret_sha256', 'hmac_compute']));

        if ($event === 'sale_complete') {
            $requested = (int) ($payload['initial_item_price'] ?? $payload['item_price'] ?? 0);
            if (! $testIpn && $requested !== (int) $payment->amount_minor) {
                return response()->json(['message' => 'Montant incohérent'], 422);
            }

            $settlement->complete($payment, [
                'status' => 'completed',
                'transaction_id' => $payload['token'] ?? $payment->gateway_transaction_id,
                'raw' => $raw,
            ]);
        } elseif ($event === 'sale_canceled' && $payment->status->value === 'pending') {
            $payment->markAsFailed('paytech_canceled');
        }

        return response()->json(['ok' => true]);
    }

    public function stripe(Request $request, PaymentSettlement $settlement): JsonResponse
    {
        $secret = (string) config('services.stripe.webhook_secret');
        if ($secret === '') {
            return response()->json(['message' => 'Webhook Stripe non configuré'], 503);
        }

        $body = $request->getContent();
        if (! StripePaymentGateway::validSignature($body, (string) $request->header('Stripe-Signature', ''), $secret)) {
            return response()->json(['message' => 'Signature invalide'], 401);
        }

        $event = json_decode($body, true) ?: [];
        $type = (string) ($event['type'] ?? '');
        $session = (array) data_get($event, 'data.object', []);
        if (! str_starts_with($type, 'checkout.session.')) {
            return response()->json(['ok' => true, 'ignored' => $type]);
        }

        $reference = (string) ($session['client_reference_id'] ?? '');
        $payment = $reference !== '' ? Payment::query()->find($reference) : null;
        $payment ??= Payment::query()->where('gateway_transaction_id', (string) ($session['id'] ?? ''))->first();
        if (! $payment) {
            // Lien de paiement fixe ou session créée hors du site : rien à rapprocher.
            return response()->json(['ok' => true, 'ignored' => 'unknown_session']);
        }

        $paid = $type === 'checkout.session.async_payment_succeeded'
            || ($type === 'checkout.session.completed' && ($session['payment_status'] ?? '') === 'paid');

        if ($paid) {
            $sameAmount = (int) ($session['amount_total'] ?? -1) === (int) $payment->amount_minor
                && strtolower((string) ($session['currency'] ?? '')) === strtolower((string) $payment->currency);
            if (! $sameAmount) {
                return response()->json(['message' => 'Montant incohérent'], 422);
            }

            $settlement->complete($payment, [
                'status' => 'completed',
                'transaction_id' => $session['id'] ?? $payment->gateway_transaction_id,
                'raw' => [
                    'event' => $event['id'] ?? null,
                    'type' => $type,
                    'session' => $session['id'] ?? null,
                    'payment_intent' => $session['payment_intent'] ?? null,
                    'livemode' => $event['livemode'] ?? null,
                ],
            ]);
        } elseif (in_array($type, ['checkout.session.async_payment_failed', 'checkout.session.expired'], true)
            && $payment->status->value === 'pending') {
            $payment->markAsFailed($type === 'checkout.session.expired' ? 'stripe_expired' : 'stripe_failed');
        }

        return response()->json(['ok' => true]);
    }

    public function paypal(Request $request, PaypalPaymentGateway $paypal, PaymentSettlement $settlement): JsonResponse
    {
        if ((string) config('services.paypal.webhook_id') === '' || ! PaypalPaymentGateway::configured()) {
            return response()->json(['message' => 'Webhook PayPal non configuré'], 503);
        }

        $event = json_decode($request->getContent(), true) ?: [];
        if (! $paypal->validWebhook($request->headers->all(), $event)) {
            return response()->json(['message' => 'Signature invalide'], 401);
        }

        $type = (string) ($event['event_type'] ?? '');
        $resource = (array) ($event['resource'] ?? []);
        $reference = (string) (data_get($resource, 'purchase_units.0.custom_id') ?: ($resource['custom_id'] ?? ''));
        $orderId = $type === 'CHECKOUT.ORDER.APPROVED'
            ? (string) ($resource['id'] ?? '')
            : (string) data_get($resource, 'supplementary_data.related_ids.order_id', '');

        $payment = $reference !== '' ? Payment::query()->find($reference) : null;
        $payment ??= $orderId !== '' ? Payment::query()->where('gateway_transaction_id', $orderId)->first() : null;
        if (! $payment || $payment->method !== PaymentMethod::PAYPAL) {
            return response()->json(['ok' => true, 'ignored' => 'unknown_order']);
        }

        $orderId = $orderId !== '' ? $orderId : (string) $payment->gateway_transaction_id;

        switch ($type) {
            case 'CHECKOUT.ORDER.APPROVED':
                $this->settlePaypal($payment, $paypal->capture($orderId), $settlement);
                break;
            case 'PAYMENT.CAPTURE.COMPLETED':
                $this->settlePaypal($payment, $paypal->verify($orderId), $settlement);
                break;
            case 'PAYMENT.CAPTURE.DENIED':
                if ($payment->status === PaymentStatus::PENDING) {
                    $payment->markAsFailed('paypal_denied');
                }
                break;
            case 'PAYMENT.CAPTURE.REFUNDED':
                if ($payment->status === PaymentStatus::COMPLETED) {
                    $payment->update(['status' => PaymentStatus::REFUNDED, 'refunded_at' => now()]);
                }
                break;
            default:
                return response()->json(['ok' => true, 'ignored' => $type]);
        }

        return response()->json(['ok' => true]);
    }

    /** Retour du payeur après validation chez PayPal : capture puis renvoi vers le site. */
    public function paypalReturn(Request $request, PaypalPaymentGateway $paypal, PaymentSettlement $settlement): RedirectResponse
    {
        $payment = Payment::query()->find((string) $request->query('payment'));
        $fallback = rtrim((string) config('app.frontend_url', config('app.url')), '/');
        if (! $payment || $payment->method !== PaymentMethod::PAYPAL || ! $payment->gateway_transaction_id) {
            return redirect()->away($fallback);
        }

        $success = (string) ($payment->metadata['success_url'] ?? $fallback);
        $cancel = (string) ($payment->metadata['cancel_url'] ?? $fallback);
        $token = (string) $request->query('token', '');
        if ($token !== '' && ! hash_equals((string) $payment->gateway_transaction_id, $token)) {
            return redirect()->away($cancel);
        }

        if ($payment->status === PaymentStatus::COMPLETED) {
            return redirect()->away($success);
        }

        $paid = $this->settlePaypal($payment, $paypal->capture((string) $payment->gateway_transaction_id), $settlement);

        return redirect()->away($paid ? $success : $cancel);
    }

    private function settlePaypal(Payment $payment, array $result, PaymentSettlement $settlement): bool
    {
        $status = (string) ($result['status'] ?? '');
        if ($status === 'declined' && $payment->status === PaymentStatus::PENDING) {
            $payment->markAsFailed('paypal_declined');

            return false;
        }
        if ($status !== 'completed') {
            return false;
        }

        $sameAmount = (string) ($result['amount'] ?? '') === PaypalPaymentGateway::settlementAmount((int) $payment->amount_minor)
            && strtoupper((string) ($result['currency'] ?? '')) === PaypalPaymentGateway::settlementCurrency();
        if (! $sameAmount) {
            Log::warning('Montant PayPal incohérent', ['payment' => $payment->id]);

            return false;
        }

        $settlement->complete($payment, $result);

        return true;
    }

    public function orangeMoney(Request $request, PaymentGatewayManager $gateways, PaymentSettlement $settlement): JsonResponse
    {
        $paymentId = (string) ($request->input('order_id') ?: $request->input('reference'));
        $payment = Payment::query()->find($paymentId);
        if (!$payment || !$payment->gateway_transaction_id) {
            return response()->json(['message' => 'Paiement introuvable'], 404);
        }

        $result = $gateways->for(PaymentMethod::ORANGE_MONEY)->verify($payment->gateway_transaction_id);
        if (($result['status'] ?? '') === 'completed') {
            $settlement->complete($payment, $result);
        }

        return response()->json(['ok' => true]);
    }
}
