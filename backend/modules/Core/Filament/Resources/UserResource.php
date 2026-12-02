<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\Resources\UserResource\Pages;
use Modules\Core\Enums\MembershipStatus;
use Modules\Core\Models\Membership;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Role;
use Modules\Core\Models\User;
use Modules\Core\Services\AccountDeletion;
use Modules\Core\Support\Impersonation;
use Modules\Core\Support\MembershipCardNumber;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'utilisateurs';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Utilisateurs';

    protected static ?string $modelLabel = 'utilisateur';

    protected static ?string $pluralModelLabel = 'utilisateurs';

    /** Qui peut gérer les utilisateurs / activer la carte de membre. */
    private static function cardManagers(): array
    {
        return ['admin', 'secretary', 'coordinator', 'section_treasurer'];
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasAnyRole(self::cardManagers()) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'secretary', 'coordinator']) ?? false;
    }

    public static function canEdit($record): bool
    {
        return self::canViewAny();
    }

    public static function canDelete($record): bool
    {
        return (auth()->user()?->hasAnyRole(['admin']) ?? false)
            && auth()->id() !== $record->getKey();
    }

    /** Raison qui empêche la suppression, ou null si elle est possible. */
    public static function deletionBlocker(User $record): ?string
    {
        if (auth()->id() === $record->getKey()) {
            return 'Vous ne pouvez pas supprimer votre propre compte.';
        }

        return AccountDeletion::blocker($record);
    }

    /** Supprime le compte ; renvoie un message d’erreur si c’est refusé. */
    public static function deleteUser(User $record): ?string
    {
        return self::deletionBlocker($record) ?? AccountDeletion::delete($record);
    }

    public static function deleteAction(string $class): \Filament\Actions\Action|Tables\Actions\Action
    {
        return $class::make('delete_user')
            ->label('Supprimer')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn (User $record): bool => self::canDelete($record))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => 'Supprimer '.$record->fullName().' ?')
            ->modalDescription('Le compte, sa carte de membre, ses adhésions et ses messages seront définitivement supprimés. Les paiements déjà reçus restent dans l’historique. Cette action est irréversible.')
            ->modalSubmitActionLabel('Supprimer définitivement');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('memberships');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Informations du compte')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('first_name')
                        ->label('Prénom')
                        ->required()
                        ->maxLength(100),
                    Forms\Components\TextInput::make('last_name')
                        ->label('Nom')
                        ->required()
                        ->maxLength(100),
                    Forms\Components\TextInput::make('email')
                        ->label('Adresse e-mail')
                        ->email()
                        ->requiredWithout('phone')
                        ->maxLength(255)
                        ->unique(table: 'users', column: 'email', ignoreRecord: true),
                    Forms\Components\TextInput::make('phone')
                        ->label('Téléphone')
                        ->tel()
                        ->requiredWithout('email')
                        ->maxLength(20)
                        ->unique(table: 'users', column: 'phone', ignoreRecord: true),
                    Forms\Components\Select::make('locale')
                        ->label('Langue')
                        ->options(['fr' => 'Français', 'en' => 'English', 'ar' => 'العربية'])
                        ->default('fr')
                        ->required(),
                    Forms\Components\TextInput::make('timezone')
                        ->label('Fuseau horaire')
                        ->default('Africa/Dakar')
                        ->required()
                        ->maxLength(50),
                    Forms\Components\TextInput::make('password')
                        ->label('Mot de passe')
                        ->password()
                        ->revealable()
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->minLength(8)
                        ->confirmed()
                        ->autocomplete('new-password'),
                    Forms\Components\TextInput::make('password_confirmation')
                        ->label('Confirmer le mot de passe')
                        ->password()
                        ->revealable()
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(false)
                        ->autocomplete('new-password'),
                ]),
            Forms\Components\Section::make('Carte de membre')
                ->description('Sans paiement intégré : activez ici l’affichage et l’impression de la carte pour ce membre (admin, secrétaire, trésorier).')
                ->columns(2)
                ->schema([
                    Forms\Components\Toggle::make('membership_card_enabled')
                        ->label('Autoriser affichage / impression de la carte')
                        ->helperText('Le membre ne peut télécharger ou imprimer sa carte que si cette option est activée.')
                        ->inline(false)
                        ->columnSpanFull(),
                    Forms\Components\FileUpload::make('avatar')
                        ->label('Photo de la carte')
                        ->image()
                        ->disk('public')
                        ->directory('avatars')
                        ->visibility('public')
                        ->imageEditor()
                        ->maxSize(4096)
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('membership_number')
                        ->label('N° de membre')
                        ->maxLength(40)
                        ->disabled()
                        ->dehydrated(false)
                        ->helperText(fn (): string => 'Attribué automatiquement à l’activation (prochain : '.MembershipCardNumber::peekNext().').'),
                    Forms\Components\TextInput::make('card_fonction')
                        ->label('Fonction')
                        ->maxLength(120)
                        ->placeholder('Ex. Guide Religieux, Membre…'),
                    Forms\Components\Select::make('card_country')
                        ->label('Pays (verso)')
                        ->options([
                            'SN' => 'Sénégal',
                            'MR' => 'Mauritanie',
                            'ML' => 'Mali',
                            'GN' => 'Guinée',
                            'GW' => 'Guinée-Bissau',
                            'GM' => 'Gambie',
                            'CI' => 'Côte d’Ivoire',
                            'BF' => 'Burkina Faso',
                            'NE' => 'Niger',
                            'TG' => 'Togo',
                            'BJ' => 'Bénin',
                            'GH' => 'Ghana',
                            'NG' => 'Nigeria',
                            'CM' => 'Cameroun',
                            'GA' => 'Gabon',
                            'CG' => 'Congo',
                            'CD' => 'RD Congo',
                            'MA' => 'Maroc',
                            'DZ' => 'Algérie',
                            'TN' => 'Tunisie',
                            'EG' => 'Égypte',
                            'FR' => 'France',
                            'BE' => 'Belgique',
                            'CH' => 'Suisse',
                            'IT' => 'Italie',
                            'ES' => 'Espagne',
                            'DE' => 'Allemagne',
                            'GB' => 'Royaume-Uni',
                            'US' => 'États-Unis',
                            'CA' => 'Canada',
                            'AE' => 'Émirats arabes unis',
                            'SA' => 'Arabie saoudite',
                            'QA' => 'Qatar',
                            'TR' => 'Türkiye',
                        ])
                        ->searchable()
                        ->default('SN')
                        ->required(),
                    Forms\Components\DatePicker::make('birth_date')
                        ->label('Date de naissance')
                        ->native(false)
                        ->displayFormat('d/m/Y'),
                    Forms\Components\TextInput::make('birth_place')
                        ->label('Lieu')
                        ->maxLength(180)
                        ->placeholder('Ex. Medina Baye Kaolack'),
                    Forms\Components\DatePicker::make('card_joined_at')
                        ->label('Date d’adhésion (carte)')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->disabled()
                        ->dehydrated(false)
                        ->helperText('Fixée automatiquement au jour de l’activation par admin / secrétaire / trésorier.'),
                ]),
            Forms\Components\Section::make('Adhésions et rôles')
                ->description('Un utilisateur peut avoir plusieurs rôles, y compris dans la même organisation.')
                ->schema([
                    Forms\Components\Repeater::make('role_assignments')
                        ->label('Rôles attribués')
                        ->helperText('Cochez un ou plusieurs rôles par organisation. Ajoutez une ligne pour une autre organisation.')
                        ->addActionLabel('Ajouter une organisation')
                        ->defaultItems(fn (string $operation): int => $operation === 'create' ? 1 : 0)
                        ->minItems(fn (string $operation): int => $operation === 'create' ? 1 : 0)
                        ->collapsible()
                        ->itemLabel(function (array $state): ?string {
                            if (blank($state['organization_id'] ?? null)) {
                                return 'Nouvelle attribution';
                            }

                            $org = Organization::query()->find($state['organization_id']);
                            $rolesCount = count($state['role_ids'] ?? []);

                            return ($org?->name ?: 'Organisation').($rolesCount > 0 ? " — {$rolesCount} rôle(s)" : '');
                        })
                        ->schema([
                            Forms\Components\Select::make('organization_id')
                                ->label('Organisation')
                                ->options(fn (): array => Organization::query()
                                    ->where('is_active', true)
                                    ->orderBy('type')
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(function (Organization $organization): array {
                                        $label = $organization->name ?: $organization->slug;
                                        if ($organization->type === \Modules\Core\Enums\OrganizationType::CENTER) {
                                            $label .= ' (centre)';
                                        }

                                        return [$organization->id => $label];
                                    })
                                    ->all())
                                ->searchable()
                                ->required()
                                ->columnSpanFull(),
                            Forms\Components\CheckboxList::make('role_ids')
                                ->label('Rôles')
                                ->options(fn (): array => Role::query()
                                    ->orderBy('display_name')
                                    ->get()
                                    ->mapWithKeys(fn (Role $role): array => [
                                        $role->id => $role->display_name ?: $role->name,
                                    ])
                                    ->all())
                                ->columns(2)
                                ->bulkToggleable()
                                ->required()
                                ->columnSpanFull(),
                            Forms\Components\Select::make('status')
                                ->label('Statut')
                                ->options(collect(MembershipStatus::cases())->mapWithKeys(
                                    fn (MembershipStatus $status): array => [$status->value => $status->label()],
                                ))
                                ->default(MembershipStatus::ACTIVE->value)
                                ->required(),
                            Forms\Components\DateTimePicker::make('joined_at')
                                ->label('Date d’adhésion')
                                ->default(now())
                                ->required(),
                        ])
                        ->columns(2),
                ]),
        ]);
    }

    /**
     * Charge les adhésions regroupées par organisation + statut (plusieurs rôles cochés).
     *
     * @return list<array{organization_id: string, role_ids: list<string>, status: string, joined_at: mixed}>
     */
    public static function roleAssignmentsFromUser(User $user): array
    {
        $groups = [];

        foreach ($user->memberships()->with('role')->orderBy('joined_at')->get() as $membership) {
            $status = $membership->status instanceof MembershipStatus
                ? $membership->status->value
                : (string) $membership->status;
            $key = $membership->organization_id.'|'.$status;

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'organization_id' => $membership->organization_id,
                    'role_ids' => [],
                    'status' => $status,
                    'joined_at' => $membership->joined_at,
                ];
            }

            $groups[$key]['role_ids'][] = $membership->role_id;
        }

        return array_values($groups);
    }

    /**
     * Synchronise les adhésions à partir du formulaire multi-rôles.
     *
     * @param  list<array{organization_id?: string, role_ids?: list<string>|string, status?: string, joined_at?: mixed}>  $assignments
     */
    public static function syncRoleAssignments(User $user, array $assignments): void
    {
        $keptIds = [];

        foreach ($assignments as $row) {
            $organizationId = $row['organization_id'] ?? null;
            $roleIds = $row['role_ids'] ?? [];
            if (! is_array($roleIds)) {
                $roleIds = filled($roleIds) ? [$roleIds] : [];
            }
            $roleIds = array_values(array_unique(array_filter($roleIds)));
            $status = $row['status'] ?? MembershipStatus::ACTIVE->value;
            $joinedAt = $row['joined_at'] ?? now();

            if (blank($organizationId) || $roleIds === []) {
                continue;
            }

            foreach ($roleIds as $roleId) {
                $membership = Membership::query()->updateOrCreate(
                    [
                        'user_id' => $user->getKey(),
                        'organization_id' => $organizationId,
                        'role_id' => $roleId,
                    ],
                    [
                        'status' => $status,
                        'joined_at' => $joinedAt,
                    ],
                );
                $keptIds[] = $membership->getKey();
            }
        }

        $query = $user->memberships();
        if ($keptIds !== []) {
            $query->whereKeyNot($keptIds);
        }
        $query->delete();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('first_name')
                    ->label('Nom')
                    ->formatStateUsing(fn (mixed $state, User $record): string => $record->fullName())
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(['first_name', 'last_name']),
                Tables\Columns\TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('phone')
                    ->label('Téléphone')
                    ->searchable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('disabled_at')
                    ->label('État du compte')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => $state ? 'Désactivé' : 'Actif')
                    ->color(fn (mixed $state): string => $state ? 'danger' : 'success'),
                Tables\Columns\IconColumn::make('membership_card_enabled')
                    ->label('Carte')
                    ->boolean()
                    ->trueIcon('heroicon-o-identification')
                    ->falseIcon('heroicon-o-minus-circle')
                    ->trueColor('success')
                    ->falseColor('gray'),
                Tables\Columns\TextColumn::make('membership_number')
                    ->label('N° membre')
                    ->toggleable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('memberships_count')
                    ->label('Adhésions')
                    ->counts('memberships')
                    ->sortable(),
                Tables\Columns\TextColumn::make('last_login_at')
                    ->label('Dernière connexion')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->placeholder('Jamais'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Inscrit le')
                    ->date('d/m/Y')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('disabled_at')
                    ->label('État du compte')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('disabled_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('disabled_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                Tables\Filters\Filter::make('has_membership')
                    ->label('Avec adhésion')
                    ->query(fn (Builder $query): Builder => $query->has('memberships')),
                Tables\Filters\Filter::make('without_membership')
                    ->label('Sans adhésion')
                    ->query(fn (Builder $query): Builder => $query->doesntHave('memberships')),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Gérer'),
                Tables\Actions\Action::make('impersonate')
                    ->label('Impersonner')
                    ->icon('heroicon-o-user-circle')
                    ->color('gray')
                    ->visible(fn (User $record): bool => Impersonation::canImpersonate(
                        auth()->user() instanceof User ? auth()->user() : null,
                        $record,
                    ))
                    ->requiresConfirmation()
                    ->modalHeading('Impersonner cet utilisateur ?')
                    ->modalDescription('Vous serez connecté sur le site public avec son compte (jeton temporaire 2 h). Votre session admin reste active : utilisez « Quitter l’impersonation » pour revenir.')
                    ->modalSubmitActionLabel('Impersonner')
                    ->action(function (User $record) {
                        $actor = auth()->user() instanceof User ? auth()->user() : null;
                        if (! Impersonation::canImpersonate($actor, $record)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Impersonation impossible')
                                ->danger()
                                ->send();

                            return;
                        }

                        return redirect()->away(Impersonation::frontendUrl($record));
                    }),
                Tables\Actions\Action::make('toggle_card')
                    ->label(fn (User $record): string => $record->membership_card_enabled ? 'Désactiver carte' : 'Activer carte')
                    ->icon('heroicon-o-identification')
                    ->color(fn (User $record): string => $record->membership_card_enabled ? 'warning' : 'success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => $record->membership_card_enabled
                        ? 'Désactiver l’impression de la carte ?'
                        : 'Activer l’affichage et l’impression de la carte ?')
                    ->modalDescription('Sans paiement intégré pour le moment : ce bouton autorise ou retire le droit d’imprimer la carte pour ce membre.')
                    ->action(function (User $record): void {
                        $enabling = ! $record->membership_card_enabled;
                        $payload = ['membership_card_enabled' => $enabling];
                        if ($enabling) {
                            if (blank($record->card_joined_at)) {
                                $payload['card_joined_at'] = now()->toDateString();
                            }
                            $on = $payload['card_joined_at'] ?? $record->card_joined_at ?? now();
                            if (blank($record->membership_number)) {
                                $payload['membership_number'] = MembershipCardNumber::allocateNext(
                                    $record->getKey(),
                                    $on,
                                );
                            }
                        }
                        $record->forceFill($payload)->save();
                        if ($enabling) {
                            MembershipCardNumber::ensureFor($record->fresh());
                            $record->refresh();
                        }

                        \Filament\Notifications\Notification::make()
                            ->title($record->membership_card_enabled
                                ? 'Carte autorisée — n° '.$record->membership_number
                                : 'Carte désactivée pour ce membre')
                            ->success()
                            ->send();
                    }),
                Tables\Actions\Action::make('toggle_account')
                    ->label(fn (User $record): string => $record->disabled_at ? 'Réactiver' : 'Désactiver')
                    ->icon(fn (User $record): string => $record->disabled_at ? 'heroicon-o-lock-open' : 'heroicon-o-no-symbol')
                    ->color(fn (User $record): string => $record->disabled_at ? 'success' : 'danger')
                    ->visible(fn (User $record): bool => auth()->id() !== $record->getKey())
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => $record->disabled_at ? 'Réactiver ce compte ?' : 'Désactiver ce compte ?')
                    ->modalDescription(fn (User $record): string => $record->disabled_at
                        ? 'L’utilisateur pourra de nouveau se connecter.'
                        : 'L’utilisateur sera déconnecté de ses sessions mobiles et ne pourra plus se connecter.')
                    ->action(function (User $record): void {
                        self::toggleAccount($record);
                    }),
                self::deleteAction(Tables\Actions\Action::class)
                    ->action(function (User $record): void {
                        $name = $record->fullName();
                        $error = self::deleteUser($record);
                        \Filament\Notifications\Notification::make()
                            ->title($error ?? 'Compte de '.$name.' supprimé')
                            ->{$error ? 'danger' : 'success'}()
                            ->send();
                    }),
            ])
            ->bulkActions([])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Aucun utilisateur')
            ->emptyStateDescription('Les comptes créés sur la plateforme apparaîtront ici.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    private static function toggleAccount(User $record): void
    {
        if ($record->disabled_at) {
            $record->forceFill(['disabled_at' => null])->save();

            \Filament\Notifications\Notification::make()
                ->title('Compte réactivé')
                ->success()
                ->send();

            return;
        }

        if ($record->memberships()
            ->where('status', 'active')
            ->whereHas('role', fn (Builder $query): Builder => $query->where('name', 'admin'))
            ->exists()) {
            $anotherAdminExists = User::query()
                ->whereNull('disabled_at')
                ->whereKeyNot($record->getKey())
                ->whereHas('memberships', fn (Builder $query): Builder => $query
                    ->where('status', 'active')
                    ->whereHas('role', fn (Builder $roleQuery): Builder => $roleQuery->where('name', 'admin')))
                ->exists();

            if (! $anotherAdminExists) {
                \Filament\Notifications\Notification::make()
                    ->title('Impossible de désactiver le dernier administrateur')
                    ->danger()
                    ->send();

                return;
            }
        }

        $record->forceFill(['disabled_at' => now()])->save();
        $record->tokens()->delete();

        \Filament\Notifications\Notification::make()
            ->title('Compte désactivé')
            ->success()
            ->send();
    }
}
