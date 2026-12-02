<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le check d’origine (nom généré, ex. payments_chk_cabc80954b) a survécu à
     * payments_method_check et refuse encore « stripe ».
     */
    public function up(): void
    {
        if (! Schema::hasTable('payments') || DB::getDriverName() !== 'pgsql') {
            return;
        }

        $legacy = DB::select(<<<'SQL'
            select conname from pg_constraint
            where conrelid = 'payments'::regclass
              and contype = 'c'
              and conname <> 'payments_method_check'
              and pg_get_constraintdef(oid) like '%(method)::text%'
        SQL);

        foreach ($legacy as $row) {
            DB::statement('ALTER TABLE payments DROP CONSTRAINT "'.str_replace('"', '', $row->conname).'"');
        }
    }

    public function down(): void
    {
        // Le check payments_method_check reste en place.
    }
};
