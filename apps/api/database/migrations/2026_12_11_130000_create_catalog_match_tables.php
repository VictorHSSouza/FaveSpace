<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plano B do catálogo. `catalog_matches` liga cada anime da fonte atual ao item equivalente numa
 * fonte nova (mal ou tmdb), automática ou manualmente. `catalog_staging` guarda os dados já baixados
 * da fonte nova para a troca ser feita de uma vez, sem chamar a API dentro da transação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('anime_id')->constrained()->cascadeOnDelete();
            $table->string('target', 20);
            $table->unsignedBigInteger('external_id')->nullable();
            // mal_id, wikidata, manual, duplicate ou none.
            $table->string('method', 20);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['anime_id', 'target']);
            $table->index(['target', 'external_id']);
        });

        Schema::create('catalog_staging', function (Blueprint $table): void {
            $table->id();
            $table->string('target', 20);
            $table->unsignedBigInteger('external_id');
            $table->json('anime');
            $table->json('relations');
            $table->timestamps();
            $table->unique(['target', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_staging');
        Schema::dropIfExists('catalog_matches');
    }
};
