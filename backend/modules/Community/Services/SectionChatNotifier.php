<?php

declare(strict_types=1);

namespace Modules\Community\Services;

use Modules\Community\Models\Discussion;
use Modules\Community\Models\DiscussionMessage;
use Modules\Core\Enums\MembershipStatus;
use Modules\Core\Enums\NotificationChannel;
use Modules\Core\Jobs\DeliverPushNotification;
use Modules\Core\Models\Membership;
use Modules\Core\Models\Notification;
use Modules\Core\Models\User;
use Modules\Dahira\Models\DahiraGroup;

class SectionChatNotifier
{
    public function notifyNewMessage(Discussion $discussion, DiscussionMessage $message, User $sender): int
    {
        if ($discussion->discussable_type !== DahiraGroup::class) {
            return 0;
        }

        $group = DahiraGroup::query()->find($discussion->discussable_id);
        if (! $group) {
            return 0;
        }

        $sectionName = $group->name_i18n['fr'] ?? 'votre section';
        $senderName = trim($sender->first_name.' '.$sender->last_name) ?: 'Un membre';
        $preview = mb_substr(trim($message->body), 0, 120);

        $userIds = Membership::query()
            ->where('organization_id', $group->organization_id)
            ->where('status', MembershipStatus::ACTIVE)
            ->where('user_id', '!=', $sender->id)
            ->pluck('user_id')
            ->unique()
            ->filter();

        // Staff national : aussi notifié s’il a l’app (abonnements push)
        $staffIds = User::query()
            ->whereHas('memberships', function ($query) {
                $query->where('status', MembershipStatus::ACTIVE)
                    ->whereHas('role', fn ($q) => $q->whereIn('name', ['admin', 'coordinator', 'secretary', 'media']));
            })
            ->whereKeyNot($sender->id)
            ->pluck('id');

        $userIds = $userIds->merge($staffIds)->unique()->values();
        $sent = 0;

        foreach ($userIds as $userId) {
            $notification = Notification::query()->create([
                'user_id' => $userId,
                'type' => 'community.chat_message',
                'channel' => NotificationChannel::IN_APP,
                'title' => 'Nouveau message — '.$sectionName,
                'message' => $senderName.' : '.$preview,
                'data' => [
                    'discussion_id' => $discussion->id,
                    'message_id' => $message->id,
                    'section' => $sectionName,
                ],
                'action_url' => '/fr/compte/tableau-de-bord',
                'sent_at' => now(),
            ]);

            DeliverPushNotification::dispatch($notification->id);
            $sent++;
        }

        return $sent;
    }
}
