<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discussion_reads', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->char('discussion_id', 26);
            $table->char('user_id', 26);
            $table->timestamp('last_read_at');
            $table->timestamps();

            $table->unique(['discussion_id', 'user_id']);
            $table->foreign('discussion_id')->references('id')->on('discussions')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discussion_reads');
    }
};
