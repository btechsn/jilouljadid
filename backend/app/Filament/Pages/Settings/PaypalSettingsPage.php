<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

class PaypalSettingsPage extends SettingsSectionPage
{
    protected static ?string $navigationLabel = 'PayPal';

    protected static ?string $title = 'Paiement PayPal';

    protected static ?string $slug = 'parametres/paypal';

    protected static ?int $navigationSort = 77;

    protected static function section(): string
    {
        return 'paypal';
    }
}
