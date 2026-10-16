<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('animes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id');
            $table->integer('mal_id')->nullable();
            $table->string('title');
            $table->string('title_english')->nullable();
            $table->string('title_japanese')->nullable();
            $table->string('type')->nullable();
            $table->integer('episodes')->nullable();
            $table->string('status')->nullable();
            $table->float('score')->nullable();
            $table->text('synopsis')->nullable();
            $table->string('image')->nullable();
            $table->string('source');
            $table->timestamps();

            $table->unique(['source', 'external_id']);
            $table->index('source');
            $table->index('mal_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('animes');
    }
};
