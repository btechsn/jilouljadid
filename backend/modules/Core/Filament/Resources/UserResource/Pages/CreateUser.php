<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources\UserResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Core\Filament\Resources\UserResource;
use Modules\Core\Models\User;
use Modules\Core\Support\MembershipCardNumber;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** @var list<array<string, mixed>> */
    private array $pendingRoleAssignments = [];

    public function getTitle(): string
    {
        return 'Créer un utilisateur';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->pendingRoleAssignments = $data['role_assignments'] ?? [];
        unset($data['role_assignments']);

        if (! ($data['membership_card_enabled'] ?? false)) {
            return $data;
        }

        $data['card_joined_at'] = $data['card_joined_at'] ?? now()->toDateString();
        if (blank($data['membership_number'] ?? null)) {
            $data['membership_number'] = MembershipCardNumber::allocateNext(null, $data['card_joined_at']);
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var User $user */
        $user = $this->record;
        UserResource::syncRoleAssignments($user, $this->pendingRoleAssignments);
        MembershipCardNumber::ensureFor($user->fresh());
    }
}
