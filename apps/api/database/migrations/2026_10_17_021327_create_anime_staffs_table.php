<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staffs', function (Blueprint $table) {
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

        Schema::create('staff_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staffs')->cascadeOnDelete();
            $table->string('image_url');
            $table->timestamps();
        });

        Schema::create('anime_staffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anime_id')->constrained('animes')->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staffs')->cascadeOnDelete();
            $table->string('role')->nullable();
            $table->timestamps();

            $table->unique(['anime_id', 'staff_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anime_staffs');
        Schema::dropIfExists('staff_images');
        Schema::dropIfExists('staffs');
    }
};
