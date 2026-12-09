<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quando a resenha de uma temporada mudou por último, para o feed mostrar resenhas de temporada
 * como já mostra as de personagem. As temporadas que já têm resenha recebem a data da versão
 * atual, então nada antigo sobe no feed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anime_lists', function (Blueprint $table) {
            $table->timestamp('review_updated_at')->nullable();
        });

        DB::table('anime_lists')->update([
            'review_updated_at' => DB::table('review_publications')
                ->join('anime_list_reviews', 'anime_list_reviews.id', '=', 'review_publications.current_anime_review_id')
                ->whereColumn('review_publications.anime_list_id', 'anime_lists.id')
                ->select('anime_list_reviews.created_at')
                ->limit(1),
        ]);
    }

    public function down(): void
    {
        Schema::table('anime_lists', function (Blueprint $table) {
            $table->dropColumn('review_updated_at');
        });
    }
};
