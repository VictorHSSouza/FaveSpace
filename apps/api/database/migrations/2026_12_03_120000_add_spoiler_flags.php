<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso de spoiler nas reviews (cada versão guarda o seu) e a preferência de quem lê de ver
 * spoilers sem o aviso. Tudo começa desligado: nada do que já existe passa a ser escondido.
 */
return new class extends Migration
{
    private const REVIEWS = ['franchise_list_reviews', 'anime_list_reviews', 'character_list_reviews'];

    public function up(): void
    {
        foreach (self::REVIEWS as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('contains_spoilers')->default(false);
            });
        }
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('show_spoilers')->default(false);
        });
    }

    public function down(): void
    {
        foreach (self::REVIEWS as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('contains_spoilers');
            });
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('show_spoilers');
        });
    }
};
