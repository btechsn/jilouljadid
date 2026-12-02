<?php

namespace Modules\Resources;

use Filament\Panel;
use Illuminate\Support\ServiceProvider;
use Modules\Resources\Console\Commands\ImportLibraryPdfsCommand;

class ResourcesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(base_path('config/zakat.php'), 'zakat');

        Panel::configureUsing(function (Panel $panel): void {
            if ($panel->getId() !== 'admin') {
                return;
            }

            // Bibliothèque publique (médiathèque → bibliothèque). Zakat / muud / récitations non exposés.
            $panel->resources([
                \Modules\Resources\Filament\Resources\LibraryItemResource::class,
            ]);
        });
    }

    public function boot(): void
    {
        $this->commands([
            ImportLibraryPdfsCommand::class,
        ]);

        $this->loadMigrationsFrom(__DIR__ . '/Database/Migrations');
        $this->loadRoutesFrom(__DIR__ . '/routes/api.php');
        $this->loadRoutesFrom(__DIR__ . '/routes/web.php');

        // Jiloul Jadid : pas de push « hadith du jour ».
    }
}
