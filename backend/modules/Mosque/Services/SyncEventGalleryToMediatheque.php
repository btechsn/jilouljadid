<?php

declare(strict_types=1);

namespace Modules\Mosque\Services;

use Modules\Community\Models\GalleryItem;
use Modules\Mosque\Models\MosqueEvent;

/**
 * Publie les photos de galerie d’un événement mosquée dans la médiathèque (gallery_items).
 */
class SyncEventGalleryToMediatheque
{
    public function sync(MosqueEvent $event): int
    {
        $paths = $event->gallery_paths;
        if (! is_array($paths)) {
            $paths = [];
        }

        $normalized = [];
        foreach ($paths as $path) {
            if (is_array($path)) {
                $path = reset($path) ?: null;
            }
            if (! is_string($path) || trim($path) === '') {
                continue;
            }
            $normalized[] = ltrim(str_replace('\\', '/', trim($path)), '/');
        }
        $normalized = array_values(array_unique($normalized));

        $eventName = trim((string) ($event->title_i18n['fr'] ?? $event->title_i18n['en'] ?? $event->title_i18n['ar'] ?? 'Événement'));
        if ($eventName === '') {
            $eventName = 'Événement';
        }

        $takenOn = optional($event->start_at)->toDateString();
        $caption = [
            'fr' => $eventName,
            'en' => trim((string) ($event->title_i18n['en'] ?? $eventName)) ?: $eventName,
            'ar' => trim((string) ($event->title_i18n['ar'] ?? $eventName)) ?: $eventName,
        ];

        $created = 0;
        foreach ($normalized as $path) {
            $exists = GalleryItem::query()
                ->where('media_path', $path)
                ->orWhere('media_path', '/'.$path)
                ->exists();

            if ($exists) {
                GalleryItem::query()
                    ->where(function ($q) use ($path) {
                        $q->where('media_path', $path)->orWhere('media_path', '/'.$path);
                    })
                    ->update([
                        'event_name' => $eventName,
                        'taken_on' => $takenOn,
                        'is_public' => true,
                        'caption_i18n' => $caption,
                    ]);

                continue;
            }

            GalleryItem::query()->create([
                'kind' => 'photo',
                'event_name' => $eventName,
                'caption_i18n' => $caption,
                'media_path' => $path,
                'thumbnail_path' => $path,
                'taken_on' => $takenOn,
                'is_public' => true,
            ]);
            $created++;
        }

        return $created;
    }

    public function syncAll(): int
    {
        $total = 0;
        MosqueEvent::query()
            ->whereNull('deleted_at')
            ->whereNotNull('gallery_paths')
            ->orderByDesc('start_at')
            ->each(function (MosqueEvent $event) use (&$total) {
                $total += $this->sync($event);
            });

        return $total;
    }
}
