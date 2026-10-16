<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_actors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id');
            $table->integer('mal_id')->nullable();
            $table->string('source');
            $table->string('name');
            $table->string('url')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_id']);
            $table->index('source');
            $table->index('mal_id');
        });

        Schema::create('voice_actor_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voice_actor_id')->constrained('voice_actors')->onDelete('cascade');
            $table->string('image_url');
            $table->timestamps();
        });

        Schema::create('character_voice_actors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained('characters')->onDelete('cascade');
            $table->foreignId('voice_actor_id')->constrained('voice_actors')->onDelete('cascade');
            $table->string('language')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_voice_actors');
        Schema::dropIfExists('voice_actor_images');
        Schema::dropIfExists('voice_actors');
    }
};
