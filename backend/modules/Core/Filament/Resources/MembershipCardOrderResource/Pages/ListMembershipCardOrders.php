<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources\MembershipCardOrderResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Modules\Core\Filament\Resources\MembershipCardOrderResource;
use Modules\Core\Services\MembershipCardCheckout;
use Modules\Core\Support\SiteSettings;

class ListMembershipCardOrders extends ListRecords
{
    protected static string $resource = MembershipCardOrderResource::class;

    public function getSubheading(): ?string
    {
        $price = MembershipCardCheckout::price();
        $online = MembershipCardCheckout::onlineMethods();

        $priceLine = $price > 0
            ? 'Prix actuel : '.number_format($price, 0, ',', ' ').' FCFA.'
            : 'Prix non fixé : les visiteurs ne peuvent pas encore commander.';
        $payLine = $online === []
            ? ' Paiement en ligne non configuré : confirmez les paiements reçus hors ligne.'
            : '';

        return $priceLine.$payLine;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('price')
                ->label('Prix de la carte')
                ->icon('heroicon-o-currency-dollar')
                ->fillForm(fn (): array => ['price' => MembershipCardCheckout::price() ?: null])
                ->form([
                    Forms\Components\TextInput::make('price')
                        ->label('Prix (FCFA)')
                        ->numeric()
                        ->minValue(100)
                        ->step(100)
                        ->required()
                        ->suffix('FCFA'),
                ])
                ->action(function (array $data): void {
                    SiteSettings::persist(['membership_card' => ['price' => (int) $data['price']]]);

                    Notification::make()->title('Prix de la carte enregistré')->success()->send();
                }),
        ];
    }
}
