<?php

declare(strict_types=1);

namespace Modules\Core\Payments;

use Modules\Core\Contracts\PaymentGateway;
use Modules\Core\Enums\PaymentMethod;

class PaymentGatewayManager
{
    public function __construct(
        private readonly WavePaymentGateway $wave,
        private readonly OrangeMoneyPaymentGateway $orangeMoney,
        private readonly StripePaymentGateway $stripe,
        private readonly PaytechPaymentGateway $paytech,
        private readonly PaypalPaymentGateway $paypal,
    ) {
    }

    public function for(PaymentMethod $method): PaymentGateway
    {
        return match ($method) {
            PaymentMethod::WAVE => self::waveDirect() || ! PaytechPaymentGateway::configured() ? $this->wave : $this->paytech,
            PaymentMethod::ORANGE_MONEY => self::orangeMoneyDirect() || ! PaytechPaymentGateway::configured() ? $this->orangeMoney : $this->paytech,
            PaymentMethod::STRIPE => $this->stripe,
            PaymentMethod::PAYPAL => $this->paypal,
            default => throw new \InvalidArgumentException('Cette méthode n\'utilise pas de passerelle.'),
        };
    }

    /**
     * Wave ou Orange Money encaissable en ligne (clés directes ou PayTech).
     */
    public static function available(PaymentMethod $method): bool
    {
        return match ($method) {
            PaymentMethod::WAVE => self::waveDirect() || PaytechPaymentGateway::configured(),
            PaymentMethod::ORANGE_MONEY => self::orangeMoneyDirect() || PaytechPaymentGateway::configured(),
            PaymentMethod::STRIPE => (string) config('services.stripe.secret') !== '',
            PaymentMethod::PAYPAL => PaypalPaymentGateway::configured(),
            default => false,
        };
    }

    private static function waveDirect(): bool
    {
        return (string) config('services.wave.key') !== '';
    }

    private static function orangeMoneyDirect(): bool
    {
        return (string) config('services.orange_money.merchant_key') !== ''
            && (string) config('services.orange_money.client_id') !== ''
            && (string) config('services.orange_money.client_secret') !== '';
    }
}
