<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studios', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id');
            $table->string('source');
            $table->string('name');
            $table->boolean('is_animation_studio')->default(false);
            $table->string('url')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_id']);
            $table->index('source');
        });

        Schema::create('anime_studios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anime_id')->constrained('animes')->cascadeOnDelete();
            $table->foreignId('studio_id')->constrained('studios')->cascadeOnDelete();
            $table->boolean('is_main')->default(false);
            $table->timestamps();

            $table->unique(['anime_id', 'studio_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anime_studios');
        Schema::dropIfExists('studios');
    }
};
