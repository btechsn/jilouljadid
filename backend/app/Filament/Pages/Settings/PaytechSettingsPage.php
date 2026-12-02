<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

class PaytechSettingsPage extends SettingsSectionPage
{
    protected static ?string $navigationLabel = 'PayTech';

    protected static ?string $title = 'Paiement PayTech';

    protected static ?string $slug = 'parametres/paytech';

    protected static ?int $navigationSort = 75;

    protected static function section(): string
    {
        return 'paytech';
    }
}
