<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes de carte de membre depuis le site : formulaire, paiement,
 * génération de la carte puis impression physique par le bureau.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_card_orders', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('user_id', 26)->index();
            $table->string('status', 20)->default('pending_payment')->index();
            $table->string('method', 30);
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3)->default('XOF');
            $table->char('payment_id', 26)->nullable();
            $table->jsonb('profile')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('printed_at')->nullable();
            $table->char('printed_by', 26)->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_card_orders');
    }
};
