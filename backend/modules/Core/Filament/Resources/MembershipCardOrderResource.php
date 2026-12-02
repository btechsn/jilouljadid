<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources;

use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Enums\PaymentMethod;
use Modules\Core\Filament\Resources\MembershipCardOrderResource\Pages;
use Modules\Core\Models\MembershipCardOrder;
use Modules\Core\Models\User;
use Modules\Core\Services\MembershipCardCheckout;
use Modules\Core\Support\Impersonation;

class MembershipCardOrderResource extends Resource
{
    protected static ?string $model = MembershipCardOrder::class;

    protected static ?string $slug = 'cartes-membre';

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Cartes de membre';

    protected static ?string $modelLabel = 'demande de carte';

    protected static ?string $pluralModelLabel = 'demandes de carte';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasAnyRole(MembershipCardCheckout::STAFF_ROLES) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = MembershipCardOrder::query()
            ->whereIn('status', [MembershipCardOrder::STATUS_PENDING, MembershipCardOrder::STATUS_PAID])
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('user.first_name')
                    ->label('Membre')
                    ->formatStateUsing(fn (mixed $state, MembershipCardOrder $record): string => $record->user?->fullName() ?? '—')
                    ->description(fn (MembershipCardOrder $record): ?string => $record->user?->phone ?: $record->user?->email)
                    ->searchable(['first_name', 'last_name', 'phone', 'email']),
                Tables\Columns\TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => MembershipCardOrder::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        MembershipCardOrder::STATUS_PENDING => 'gray',
                        MembershipCardOrder::STATUS_PAID => 'warning',
                        MembershipCardOrder::STATUS_PRINTED => 'success',
                        default => 'danger',
                    }),
                Tables\Columns\TextColumn::make('amount_minor')
                    ->label('Montant')
                    ->formatStateUsing(fn (int $state): string => number_format($state, 0, ',', ' ').' FCFA'),
                Tables\Columns\TextColumn::make('method')
                    ->label('Paiement')
                    ->formatStateUsing(fn (string $state, MembershipCardOrder $record): string => match (true) {
                        $state === PaymentMethod::CASH->value => 'Auprès du bureau',
                        $record->payment_id === null => (PaymentMethod::tryFrom($state)?->label() ?? $state).' (transfert à vérifier)',
                        default => PaymentMethod::tryFrom($state)?->label() ?? $state,
                    }),
                Tables\Columns\TextColumn::make('user.membership_number')
                    ->label('N° carte')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Demandée le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('paid_at')
                    ->label('Payée le')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                Tables\Columns\TextColumn::make('printed_at')
                    ->label('Imprimée le')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Statut')
                    ->options(MembershipCardOrder::statusLabels()),
            ])
            ->actions([
                Tables\Actions\Action::make('confirmPayment')
                    ->label('Confirmer le paiement')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (MembershipCardOrder $record): bool => $record->status === MembershipCardOrder::STATUS_PENDING)
                    ->requiresConfirmation()
                    ->modalHeading('Confirmer le paiement de la carte ?')
                    ->modalDescription('À utiliser quand le membre a payé hors ligne (espèces, transfert Wave / Orange Money). La carte sera générée et numérotée.')
                    ->action(function (MembershipCardOrder $record): void {
                        app(MembershipCardCheckout::class)->fulfill($record);

                        Notification::make()
                            ->title('Paiement confirmé — carte générée')
                            ->success()
                            ->send();
                    }),
                Tables\Actions\Action::make('printCard')
                    ->label('Imprimer la carte')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->visible(fn (MembershipCardOrder $record): bool => $record->isPaid()
                        && $record->user !== null
                        && Impersonation::canImpersonate(
                            auth()->user() instanceof User ? auth()->user() : null,
                            $record->user,
                        ))
                    ->requiresConfirmation()
                    ->modalHeading('Ouvrir la carte du membre ?')
                    ->modalDescription('Le site s’ouvre sur le compte du membre (jeton temporaire 2 h) : utilisez « Imprimer la carte » dans son tableau de bord.')
                    ->modalSubmitActionLabel('Ouvrir')
                    ->action(fn (MembershipCardOrder $record) => redirect()->away(Impersonation::frontendUrl($record->user))),
                Tables\Actions\Action::make('markPrinted')
                    ->label('Marquer imprimée')
                    ->icon('heroicon-o-check-badge')
                    ->color('primary')
                    ->visible(fn (MembershipCardOrder $record): bool => $record->status === MembershipCardOrder::STATUS_PAID)
                    ->requiresConfirmation()
                    ->action(function (MembershipCardOrder $record): void {
                        $record->update([
                            'status' => MembershipCardOrder::STATUS_PRINTED,
                            'printed_at' => now(),
                            'printed_by' => auth()->id(),
                        ]);

                        Notification::make()->title('Carte marquée comme imprimée')->success()->send();
                    }),
                Tables\Actions\Action::make('editUser')
                    ->label('Fiche membre')
                    ->icon('heroicon-o-user')
                    ->color('gray')
                    ->visible(fn (MembershipCardOrder $record): bool => $record->user !== null && UserResource::canViewAny())
                    ->url(fn (MembershipCardOrder $record): string => UserResource::getUrl('edit', ['record' => $record->user_id])),
                Tables\Actions\Action::make('cancel')
                    ->label('Annuler')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (MembershipCardOrder $record): bool => $record->status === MembershipCardOrder::STATUS_PENDING)
                    ->requiresConfirmation()
                    ->action(fn (MembershipCardOrder $record) => $record->update(['status' => MembershipCardOrder::STATUS_CANCELLED])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMembershipCardOrders::route('/'),
        ];
    }
}
