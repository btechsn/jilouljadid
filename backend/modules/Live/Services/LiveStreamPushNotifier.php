<?php

declare(strict_types=1);

namespace Modules\Live\Services;

use Modules\Core\Services\MemberPushBroadcaster;
use Modules\Live\Models\LiveStream;

class LiveStreamPushNotifier
{
    public function __construct(
        private readonly MemberPushBroadcaster $broadcaster,
    ) {}

    public function notifyWentLive(LiveStream $stream): void
    {
        $title = $stream->getLocalizedTitle('fr') ?: 'Direct en cours';
        $message = 'Un direct vient de démarrer — rejoignez-le maintenant.';

        $this->broadcaster->broadcast(
            type: 'live.started',
            title: 'Direct en cours',
            message: mb_substr("{$title} — {$message}", 0, 180),
            actionUrl: $this->urlFor($stream),
            data: [
                'category' => 'live',
                'stream_id' => $stream->id,
                'status' => 'live',
            ],
            dedupeKey: 'stream_id',
        );
    }

    public function notifyScheduled(LiveStream $stream): void
    {
        $title = $stream->getLocalizedTitle('fr') ?: 'Direct à venir';
        $when = $stream->scheduled_at
            ? $stream->scheduled_at->timezone(config('app.timezone') ?: 'Africa/Dakar')->format('d/m/Y H:i')
            : null;
        $message = $when
            ? "Programmé le {$when}."
            : 'Un nouveau direct a été annoncé.';

        $this->broadcaster->broadcast(
            type: 'live.scheduled',
            title: 'Direct programmé',
            message: mb_substr("{$title} — {$message}", 0, 180),
            actionUrl: $this->urlFor($stream),
            data: [
                'category' => 'live',
                'stream_id' => $stream->id,
                'status' => 'scheduled',
            ],
            dedupeKey: 'stream_id',
        );
    }

    private function urlFor(LiveStream $stream): string
    {
        $frontend = rtrim((string) config('app.frontend_url', config('app.url')), '/');

        return "{$frontend}/fr/direct/{$stream->id}";
    }
}
