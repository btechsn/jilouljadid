<?php

namespace Modules\Dahira\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Dahira\Filament\Concerns\ScopesToDahira;
use Modules\Dahira\Filament\Resources\JoinRequestResource\Pages;
use Modules\Dahira\Models\DahiraJoinRequest;
use Modules\Dahira\Services\DahiraAccess;
use Modules\Dahira\Services\JoinRequestService;

class JoinRequestResource extends Resource
{
    use ScopesToDahira;

    public static function canViewAny(): bool
    {
        return \Modules\Core\Support\PanelAccess::allows('dahira_office');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->where('status', 'pending')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected static function officerRoles(): array
    {
        return DahiraAccess::OFFICER_ROLES;
    }

    protected static ?string $model = DahiraJoinRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationGroup = 'Sections';

    protected static ?string $navigationLabel = 'Demandes d\'adhésion';

    protected static ?string $modelLabel = 'Demande d\'adhésion';

    protected static ?string $pluralModelLabel = 'Demandes d\'adhésion';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'demandes-adhesion';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('dahira_group_id')
                ->label('Dahira')
                ->relationship('group', 'id')
                ->getOptionLabelFromRecordUsing(fn ($record) => $record->name_i18n['fr'] ?? $record->id)
                ->disabled(),
            Forms\Components\TextInput::make('first_name')->label('Prénom')->disabled(),
            Forms\Components\TextInput::make('last_name')->label('Nom')->disabled(),
            Forms\Components\TextInput::make('phone')->label('Téléphone')->disabled(),
            Forms\Components\TextInput::make('email')->label('E-mail')->disabled(),
            Forms\Components\Textarea::make('message')->label('Message')->disabled(),
            Forms\Components\Select::make('status')
                ->label('Statut')
                ->options([
                    'pending' => 'En attente',
                    'approved' => 'Acceptée',
                    'rejected' => 'Refusée',
                ])
                ->disabled(),
            Forms\Components\Textarea::make('review_note')->label('Note de validation'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('group.name_i18n.fr')->label('Dahira')->searchable(),
                Tables\Columns\TextColumn::make('last_name')->label('Nom')->searchable(),
                Tables\Columns\TextColumn::make('first_name')->label('Prénom')->searchable(),
                Tables\Columns\TextColumn::make('phone')->label('Téléphone')->searchable(),
                Tables\Columns\TextColumn::make('email')->label('E-mail')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'En attente',
                        'approved' => 'Acceptée',
                        'rejected' => 'Refusée',
                        default => $state,
                    }),
                Tables\Columns\TextColumn::make('created_at')->label('Reçue le')->dateTime()->sortable(),
                Tables\Columns\TextColumn::make('reviewed_at')->label('Traitée le')->dateTime()->placeholder('—'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options([
                    'pending' => 'En attente',
                    'approved' => 'Acceptée',
                    'rejected' => 'Refusée',
                ]),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Accepter')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (DahiraJoinRequest $record) => $record->status === 'pending')
                    ->form([
                        Forms\Components\Textarea::make('review_note')->label('Note (optionnel)'),
                    ])
                    ->action(function (DahiraJoinRequest $record, array $data, JoinRequestService $service) {
                        $result = $service->approve($record, auth()->user(), $data['review_note'] ?? null);
                        static::notifyDelivery($result['delivery']);
                    }),
                Tables\Actions\Action::make('reject')
                    ->label('Refuser')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (DahiraJoinRequest $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->form([
                        Forms\Components\Textarea::make('review_note')->label('Motif (optionnel)'),
                    ])
                    ->action(function (DahiraJoinRequest $record, array $data, JoinRequestService $service) {
                        $service->reject($record, auth()->user(), $data['review_note'] ?? null);
                        Notification::make()->title('Demande refusée')->warning()->send();
                    }),
                Tables\Actions\Action::make('resendInvite')
                    ->label('Renvoyer invitation')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->visible(fn (DahiraJoinRequest $record) => $record->status === 'approved')
                    ->action(function (DahiraJoinRequest $record, JoinRequestService $service) {
                        $delivery = $service->resendInvite($record);
                        static::notifyDelivery($delivery, resent: true);
                    }),
                Tables\Actions\Action::make('openWhatsApp')
                    ->label('WhatsApp')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn (DahiraJoinRequest $record) => $record->status === 'approved')
                    ->action(function (DahiraJoinRequest $record, JoinRequestService $service) {
                        $delivery = $service->resendInvite($record);
                        $url = $delivery['whatsapp_url'] ?? null;
                        if (! $url) {
                            Notification::make()
                                ->title('Impossible d\'ouvrir WhatsApp')
                                ->body('Numéro invalide ou invitation indisponible.')
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Message WhatsApp prêt')
                            ->body('Le lien de création de mot de passe est inclus.')
                            ->success()
                            ->actions([
                                \Filament\Notifications\Actions\Action::make('wa')
                                    ->label('Ouvrir WhatsApp')
                                    ->url($url)
                                    ->openUrlInNewTab(),
                            ])
                            ->persistent()
                            ->send();
                    }),
                Tables\Actions\ViewAction::make(),
            ]);
    }

    /**
     * @param  array{email: bool, whatsapp: bool, setup_link: string, whatsapp_url: ?string}  $delivery
     */
    protected static function notifyDelivery(array $delivery, bool $resent = false): void
    {
        $parts = [];
        $parts[] = $delivery['email'] ? 'e-mail envoyé' : 'e-mail non envoyé';
        $parts[] = $delivery['whatsapp'] ? 'WhatsApp API envoyé' : 'WhatsApp API non envoyé';

        $body = implode(' · ', $parts);
        if (! empty($delivery['setup_link'])) {
            $body .= "\nLien inclus dans le message WhatsApp.";
        }

        $notification = Notification::make()
            ->title($resent ? 'Invitation renvoyée' : 'Demande acceptée')
            ->body($body)
            ->success()
            ->persistent();

        if (! empty($delivery['whatsapp_url'])) {
            $notification->actions([
                \Filament\Notifications\Actions\Action::make('wa')
                    ->label('Ouvrir WhatsApp (avec lien)')
                    ->url($delivery['whatsapp_url'])
                    ->openUrlInNewTab(),
            ]);
        }

        $notification->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJoinRequests::route('/'),
            'view' => Pages\ViewJoinRequest::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
