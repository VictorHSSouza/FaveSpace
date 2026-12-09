<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso de estreia de temporada nova. O catálogo guarda a estreia como data completa mesmo quando
 * só conhece o mês ou o ano (2027-01-01 para "2027"), então `start_date_precision` diz o quanto
 * dela é real: day, month ou year; nulo nos animes importados antes, até a próxima importação.
 * `notifications.anime_id` liga o aviso à temporada, para não avisar a mesma pessoa duas vezes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('animes', function (Blueprint $table): void {
            $table->string('start_date_precision', 5)->nullable();
        });
        Schema::table('notifications', function (Blueprint $table): void {
            $table->foreignId('anime_id')->nullable()->constrained('animes')->nullOnDelete();
            $table->index(['notifiable_id', 'anime_id'], 'notifications_owner_anime');
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_owner_anime');
            $table->dropConstrainedForeignId('anime_id');
        });
        Schema::table('animes', function (Blueprint $table): void {
            $table->dropColumn('start_date_precision');
        });
    }
};
