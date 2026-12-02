<?php

namespace Modules\Community\Services;

use Modules\Community\Models\Discussion;
use Modules\Community\Models\DiscussionParticipant;
use Modules\Community\Models\PrivateThread;
use Modules\Core\Enums\MembershipStatus;
use Modules\Core\Models\User;
use Modules\Dahira\Models\DahiraGroup;
use Modules\Education\Models\Promotion;

class DiscussionAccess
{
    public function canAccess(User $user, Discussion $discussion): bool
    {
        if ($discussion->isPrivate()
            || $discussion->discussable_type === PrivateThread::MORPH
            || $discussion->discussable_type === 'dm') {
            return DiscussionParticipant::query()
                ->where('discussion_id', $discussion->id)
                ->where('user_id', $user->id)
                ->exists()
                || $user->hasAnyRole(['admin', 'coordinator', 'secretary']);
        }

        if ($user->hasAnyRole(['admin', 'coordinator', 'secretary', 'media'])) {
            return true;
        }

        if ($discussion->discussable_type === DahiraGroup::class || $discussion->discussable_type === 'Modules\\Dahira\\Models\\DahiraGroup') {
            $group = DahiraGroup::query()->find($discussion->discussable_id);
            if (! $group) {
                return false;
            }

            return $user->memberships()
                ->where('status', MembershipStatus::ACTIVE)
                ->where('organization_id', $group->organization_id)
                ->exists();
        }

        // Compat héritage promotions (non utilisé côté JJ)
        if ($discussion->discussable_type === Promotion::class) {
            $promotion = Promotion::find($discussion->discussable_id);
            if (! $promotion) {
                return false;
            }

            return $promotion->main_teacher_id === $user->id;
        }

        return false;
    }

    public function isModerator(User $user, Discussion $discussion): bool
    {
        if ($discussion->isPrivate()) {
            return DiscussionParticipant::query()
                ->where('discussion_id', $discussion->id)
                ->where('user_id', $user->id)
                ->exists();
        }

        if ($user->hasAnyRole(['admin', 'coordinator', 'secretary', 'section_lead', 'section_secretary'])) {
            return true;
        }

        return false;
    }
}
