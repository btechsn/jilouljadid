<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dahira_join_requests', function (Blueprint $table) {
            $table->string('email', 180)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('dahira_join_requests', function (Blueprint $table) {
            $table->dropColumn('email');
        });
    }
};
