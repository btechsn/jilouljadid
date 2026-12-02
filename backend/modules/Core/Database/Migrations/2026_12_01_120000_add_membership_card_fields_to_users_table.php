<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Carte de membre : infos affichées + droit d’impression activé
 * manuellement par admin / secrétaire / trésorier (pas de paiement auto).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('membership_card_enabled')->default(false)->after('avatar');
            $table->string('membership_number', 40)->nullable()->unique()->after('membership_card_enabled');
            $table->date('birth_date')->nullable()->after('membership_number');
            $table->string('birth_place', 180)->nullable()->after('birth_date');
            $table->string('card_fonction', 120)->nullable()->after('birth_place');
            $table->date('card_joined_at')->nullable()->after('card_fonction');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'membership_card_enabled',
                'membership_number',
                'birth_date',
                'birth_place',
                'card_fonction',
                'card_joined_at',
            ]);
        });
    }
};
