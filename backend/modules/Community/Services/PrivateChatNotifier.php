<?php

declare(strict_types=1);

namespace Modules\Community\Services;

use Modules\Community\Models\Discussion;
use Modules\Community\Models\DiscussionMessage;
use Modules\Core\Enums\NotificationChannel;
use Modules\Core\Jobs\DeliverPushNotification;
use Modules\Core\Models\Notification;
use Modules\Core\Models\User;

class PrivateChatNotifier
{
    public function notifyNewMessage(Discussion $discussion, DiscussionMessage $message, User $sender): int
    {
        if (! $discussion->isPrivate()) {
            return 0;
        }

        $senderName = trim($sender->first_name.' '.$sender->last_name) ?: 'Un membre';
        $preview = mb_substr(trim($message->body), 0, 120);

        $recipientIds = $discussion->participants()
            ->where('user_id', '!=', $sender->id)
            ->pluck('user_id');

        $sent = 0;
        foreach ($recipientIds as $userId) {
            $notification = Notification::query()->create([
                'user_id' => $userId,
                'type' => 'community.direct_message',
                'channel' => NotificationChannel::IN_APP,
                'title' => 'Message de '.$senderName,
                'message' => $preview,
                'data' => [
                    'discussion_id' => $discussion->id,
                    'message_id' => $message->id,
                    'kind' => 'dm',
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
