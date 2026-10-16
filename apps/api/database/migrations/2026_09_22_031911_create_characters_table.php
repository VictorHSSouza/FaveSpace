<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('characters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id');
            $table->integer('mal_id')->nullable();
            $table->string('source');
            $table->string('name');
            $table->string('name_kanji')->nullable();
            $table->text('about')->nullable();
            $table->string('url')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_id']);
            $table->index('source');
            $table->index('mal_id');
        });

        Schema::create('character_nicknames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained('characters')->onDelete('cascade');
            $table->string('nickname');
            $table->timestamps();
        });

        Schema::create('character_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained('characters')->onDelete('cascade');
            $table->string('image_url');
            $table->timestamps();
        });

        Schema::create('anime_character', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anime_id')->constrained('animes')->onDelete('cascade');
            $table->foreignId('character_id')->constrained('characters')->onDelete('cascade');
            $table->string('role')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anime_character');
        Schema::dropIfExists('character_images');
        Schema::dropIfExists('character_nicknames');
        Schema::dropIfExists('characters');
    }
};
