<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id');
            $table->string('source');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category')->nullable();
            $table->boolean('is_general_spoiler')->default(false);
            $table->boolean('is_adult')->default(false);
            $table->timestamps();

            $table->unique(['source', 'external_id']);
            $table->index('source');
        });

        Schema::create('anime_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anime_id')->constrained('animes')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->unsignedSmallInteger('rank')->nullable();
            $table->boolean('is_media_spoiler')->default(false);
            $table->timestamps();

            $table->unique(['anime_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anime_tags');
        Schema::dropIfExists('tags');
    }
};
