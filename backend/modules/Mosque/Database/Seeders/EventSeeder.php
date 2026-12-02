<?php

namespace Modules\Mosque\Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Les événements se gèrent uniquement via le back-office (plus de données de démo).
 */
class EventSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('⏭ EventSeeder : aucun événement de démo (contenu BO uniquement).');
    }
}
