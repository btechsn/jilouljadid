<?php

namespace Modules\Mosque;

use Filament\Panel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Core\Events\AssistantKnowledgeCollecting;
use Modules\Core\Events\PublicSearchRunning;
use Modules\Mosque\Listeners\CollectMosqueAssistantKnowledge;
use Modules\Mosque\Listeners\SearchPublishedKhutbas;
use Modules\Mosque\Services\HijriCalendarService;
use Modules\Mosque\Services\PrayerTimeService;

class MosqueServiceProvider extends ServiceProvider
{
    protected string $namespace = 'Modules\Mosque';

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/Database/Migrations');
        $this->loadRoutesFrom(__DIR__ . '/routes/api.php');
        $this->loadRoutesFrom(__DIR__ . '/routes/web.php');
        Event::listen(PublicSearchRunning::class, SearchPublishedKhutbas::class);
        Event::listen(AssistantKnowledgeCollecting::class, CollectMosqueAssistantKnowledge::class);
        
        // Register observers
        \Modules\Mosque\Models\PrayerTime::observe(\Modules\Mosque\Observers\PrayerTimeObserver::class);
        \Modules\Mosque\Models\MosqueEvent::observe(\Modules\Mosque\Observers\MosqueEventObserver::class);

        // Jiloul Jadid : pas de commandes / push « heure de prière ».
    }

    public function register(): void
    {
        Panel::configureUsing(function (Panel $panel): void {
            if ($panel->getId() !== 'admin') {
                return;
            }

            $panel->resources([
                \Modules\Mosque\Filament\Resources\EventResource::class,
                \Modules\Mosque\Filament\Resources\EventRegistrationResource::class,
            ]);
        });

        // Enregistrer les services
        $this->app->singleton(PrayerTimeService::class);
        $this->app->singleton(HijriCalendarService::class);
    }
}
