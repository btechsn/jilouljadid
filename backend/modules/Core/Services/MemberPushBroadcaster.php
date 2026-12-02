<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Enums\NotificationChannel;
use Modules\Core\Jobs\DeliverPushNotification;
use Modules\Core\Models\Notification;
use Modules\Core\Models\User;

/**
 * Diffuse une notification in-app + push à tous les comptes inscrits.
 */
class MemberPushBroadcaster
{
    public function broadcast(
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        array $data = [],
        string $dedupeKey = 'id',
    ): int {
        $dedupeValue = $data[$dedupeKey] ?? null;
        $sent = 0;

        User::query()
            ->select('id')
            ->orderBy('id')
            ->chunkById(200, function ($users) use (
                $type,
                $title,
                $message,
                $actionUrl,
                $data,
                $dedupeKey,
                $dedupeValue,
                &$sent,
            ): void {
                foreach ($users as $user) {
                    if ($dedupeValue !== null) {
                        $exists = Notification::query()
                            ->where('user_id', $user->id)
                            ->where('type', $type)
                            ->where("data->{$dedupeKey}", $dedupeValue)
                            ->where('created_at', '>=', now()->subDay())
                            ->exists();

                        if ($exists) {
                            continue;
                        }
                    }

                    $notification = Notification::query()->create([
                        'user_id' => $user->id,
                        'type' => $type,
                        'channel' => NotificationChannel::IN_APP,
                        'title' => $title,
                        'message' => $message,
                        'data' => $data,
                        'action_url' => $actionUrl,
                        'sent_at' => now(),
                    ]);

                    DeliverPushNotification::dispatch($notification->id);
                    $sent++;
                }
            });

        return $sent;
    }
}
