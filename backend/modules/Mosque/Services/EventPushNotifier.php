<?php

declare(strict_types=1);

namespace Modules\Mosque\Services;

use Modules\Core\Services\MemberPushBroadcaster;
use Modules\Mosque\Models\MosqueEvent;

class EventPushNotifier
{
    public function __construct(
        private readonly MemberPushBroadcaster $broadcaster,
    ) {}

    public function notifyPublished(MosqueEvent $event): void
    {
        if (in_array($event->status, ['cancelled', 'completed'], true)) {
            return;
        }

        $title = $event->getTitle('fr') ?: 'Nouvel événement';
        $when = $event->start_at
            ? $event->start_at->timezone(config('app.timezone') ?: 'Africa/Dakar')->format('d/m/Y H:i')
            : null;
        $message = $when
            ? "Prévu le {$when}."
            : 'Un nouvel événement a été publié.';

        $this->broadcaster->broadcast(
            type: 'event.published',
            title: 'Nouvel événement',
            message: mb_substr("{$title} — {$message}", 0, 180),
            actionUrl: $this->urlFor($event),
            data: [
                'category' => 'announcements',
                'event_id' => $event->id,
                'status' => $event->status,
            ],
            dedupeKey: 'event_id',
        );
    }

    private function urlFor(MosqueEvent $event): string
    {
        $frontend = rtrim((string) config('app.frontend_url', config('app.url')), '/');

        return "{$frontend}/fr/evenements/{$event->id}";
    }
}
