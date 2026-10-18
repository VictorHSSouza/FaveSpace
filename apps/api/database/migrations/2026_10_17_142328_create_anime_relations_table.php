<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anime_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anime_id')->constrained('animes')->cascadeOnDelete();
            $table->foreignId('related_anime_id')->constrained('animes')->cascadeOnDelete();
            $table->string('relation_type');
            $table->timestamps();

            $table->unique(['anime_id', 'related_anime_id', 'relation_type']);
            $table->index('anime_id');
            $table->index('related_anime_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anime_relations');
    }
};
