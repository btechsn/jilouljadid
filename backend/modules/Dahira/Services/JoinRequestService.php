<?php

namespace Modules\Dahira\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Enums\MembershipStatus;
use Modules\Core\Models\Membership;
use Modules\Core\Models\Role;
use Modules\Core\Models\User;
use Modules\Dahira\Models\DahiraJoinRequest;
use RuntimeException;

class JoinRequestService
{
    public function __construct(
        private readonly JoinApprovalNotifier $notifier,
    ) {
    }

    /**
     * @return array{request: DahiraJoinRequest, delivery: array{email: bool, whatsapp: bool, setup_link: string, whatsapp_url: ?string}}
     */
    public function approve(DahiraJoinRequest $request, User $reviewer, ?string $note = null): array
    {
        if ($request->status !== 'pending') {
            throw new RuntimeException('Cette demande a déjà été traitée.');
        }

        $group = $request->group()->with('organization')->firstOrFail();
        $role = Role::query()->where('name', 'section_member')->firstOrFail();

        $approved = DB::transaction(function () use ($request, $reviewer, $note, $group, $role) {
            $user = User::query()->where('phone', $request->phone)->first();

            if (!$user && $request->email) {
                $user = User::query()->where('email', $request->email)->first();
            }

            if (!$user) {
                $user = User::query()->create([
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'phone' => $request->phone,
                    'email' => $request->email,
                    'password' => Str::password(32),
                    'locale' => 'fr',
                    'timezone' => 'Africa/Dakar',
                ]);
            } else {
                $user->fill([
                    'first_name' => $user->first_name ?: $request->first_name,
                    'last_name' => $user->last_name ?: $request->last_name,
                    'phone' => $user->phone ?: $request->phone,
                    'email' => $user->email ?: $request->email,
                ])->save();
            }

            $membership = Membership::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'organization_id' => $group->organization_id,
                    'role_id' => $role->id,
                ],
                [
                    'status' => MembershipStatus::ACTIVE,
                    'joined_at' => now(),
                    'notes' => $note,
                ]
            );

            $request->update([
                'status' => 'approved',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'membership_id' => $membership->id,
                'review_note' => $note,
            ]);

            return [
                'request' => $request->fresh(['group', 'membership', 'reviewer']),
                'user' => $user->fresh(),
            ];
        });

        $delivery = $this->notifier->notify($approved['request'], $approved['user']);

        return [
            'request' => $approved['request'],
            'delivery' => $delivery,
        ];
    }

    /**
     * @return array{email: bool, whatsapp: bool, setup_link: string, whatsapp_url: ?string}
     */
    public function resendInvite(DahiraJoinRequest $request): array
    {
        if ($request->status !== 'approved' || !$request->membership_id) {
            throw new RuntimeException('Seules les demandes acceptées peuvent recevoir une invitation.');
        }

        $request->loadMissing(['membership.user', 'group']);

        $user = $request->membership?->user
            ?? User::query()->where('phone', $request->phone)->first()
            ?? ($request->email ? User::query()->where('email', $request->email)->first() : null);

        if (!$user) {
            throw new RuntimeException('Compte membre introuvable pour cette demande.');
        }

        if (!$user->email && $request->email) {
            $user->update(['email' => $request->email]);
            $user->refresh();
        }

        return $this->notifier->notify($request->loadMissing('group'), $user);
    }

    public function reject(DahiraJoinRequest $request, User $reviewer, ?string $note = null): DahiraJoinRequest
    {
        if ($request->status !== 'pending') {
            throw new RuntimeException('Cette demande a déjà été traitée.');
        }

        $request->update([
            'status' => 'rejected',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);

        return $request->fresh(['group', 'reviewer']);
    }
}
