<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources\UserResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Modules\Core\Filament\Resources\UserResource;
use Modules\Core\Models\User;
use Modules\Core\Support\Impersonation;
use Modules\Core\Support\MembershipCardNumber;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var list<array<string, mixed>> */
    private array $pendingRoleAssignments = [];

    public function getTitle(): string
    {
        return 'Gérer l’utilisateur';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('impersonate')
                ->label('Impersonner')
                ->icon('heroicon-o-user-circle')
                ->color('gray')
                ->visible(fn (): bool => Impersonation::canImpersonate(
                    auth()->user() instanceof User ? auth()->user() : null,
                    $this->getRecord(),
                ))
                ->requiresConfirmation()
                ->modalHeading('Impersonner cet utilisateur ?')
                ->modalDescription('Vous serez connecté sur le site public avec son compte (jeton temporaire 2 h). Votre session admin reste active.')
                ->modalSubmitActionLabel('Impersonner')
                ->action(function () {
                    /** @var User $record */
                    $record = $this->getRecord();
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
            UserResource::deleteAction(Actions\Action::class)
                ->record($this->getRecord())
                ->action(function () {
                    /** @var User $record */
                    $record = $this->getRecord();
                    $name = $record->fullName();
                    if ($error = UserResource::deleteUser($record)) {
                        \Filament\Notifications\Notification::make()->title($error)->danger()->send();

                        return;
                    }
                    \Filament\Notifications\Notification::make()->title('Compte de '.$name.' supprimé')->success()->send();

                    return redirect(UserResource::getUrl('index'));
                }),
            Actions\Action::make('back')
                ->label('Retour à la liste')
                ->icon('heroicon-o-arrow-left')
                ->url(UserResource::getUrl('index')),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $record */
        $record = $this->getRecord();
        $data['role_assignments'] = UserResource::roleAssignmentsFromUser($record);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->pendingRoleAssignments = $data['role_assignments'] ?? [];
        unset($data['role_assignments']);

        $enabling = (bool) ($data['membership_card_enabled'] ?? false);
        if (! $enabling) {
            return $data;
        }

        /** @var User $record */
        $record = $this->record;

        if (blank($record->card_joined_at)) {
            $data['card_joined_at'] = now()->toDateString();
        }

        if (blank($record->membership_number)) {
            $on = $data['card_joined_at'] ?? $record->card_joined_at ?? now();
            $data['membership_number'] = MembershipCardNumber::allocateNext($record->getKey(), $on);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var User $user */
        $user = $this->record;
        UserResource::syncRoleAssignments($user, $this->pendingRoleAssignments);
        MembershipCardNumber::ensureFor($user->fresh());
    }

    protected function getRedirectUrl(): string
    {
        return UserResource::getUrl('index');
    }
}
