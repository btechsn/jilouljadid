<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mosque_events', function (Blueprint $table) {
            if (! Schema::hasColumn('mosque_events', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(0)->after('is_featured');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mosque_events', function (Blueprint $table) {
            if (Schema::hasColumn('mosque_events', 'sort_order')) {
                $table->dropColumn('sort_order');
            }
        });
    }
};
