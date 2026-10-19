<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anime_video_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('anime_video_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('anime_videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('franchise_id');
            $table->foreignId('anime_video_type_id')->constrained('anime_video_types')->restrictOnDelete();
            $table->foreignId('anime_video_source_id')->constrained('anime_video_sources')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('url');
            $table->string('thumbnail_url')->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();

            $table->index(['franchise_id', 'is_public']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anime_videos');
        Schema::dropIfExists('anime_video_types');
        Schema::dropIfExists('anime_video_sources');
    }
};
