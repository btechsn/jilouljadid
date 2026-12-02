<?php

declare(strict_types=1);

namespace Modules\Mosque\Observers;

use Modules\Mosque\Models\MosqueEvent;
use Modules\Mosque\Services\EventPushNotifier;

class MosqueEventObserver
{
    public function created(MosqueEvent $event): void
    {
        if (in_array($event->status, ['cancelled', 'completed'], true)) {
            return;
        }

        app(EventPushNotifier::class)->notifyPublished($event);
    }

    public function updated(MosqueEvent $event): void
    {
        if (in_array($event->status, ['cancelled', 'completed'], true)) {
            return;
        }

        // Nouvelle publication / remise en ligne uniquement.
        if ($event->wasChanged('status') && in_array($event->getOriginal('status'), ['cancelled', 'completed', null], true)) {
            app(EventPushNotifier::class)->notifyPublished($event);
        }
    }
}
