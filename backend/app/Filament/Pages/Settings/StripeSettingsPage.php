<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

class StripeSettingsPage extends SettingsSectionPage
{
    protected static ?string $navigationLabel = 'Stripe';

    protected static ?string $title = 'Paiement Stripe';

    protected static ?string $slug = 'parametres/stripe';

    protected static ?int $navigationSort = 76;

    protected static function section(): string
    {
        return 'stripe';
    }
}
