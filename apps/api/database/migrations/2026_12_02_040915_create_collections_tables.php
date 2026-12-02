<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coleções temáticas ("Animes para chorar", "Melhores vilões"): uma lista ordenada de
 * animes ou de personagens, com nota por item, que outras pessoas seguem e comentam.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->string('kind', 20); // anime | character
            $table->string('visibility', 20)->default('public');
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('collection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('franchise_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('character_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('note', 280)->nullable();
            $table->timestamps();
            $table->unique(['collection_id', 'franchise_id']);
            $table->unique(['collection_id', 'character_id']);
            $table->index(['collection_id', 'position']);
        });

        Schema::create('collection_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['collection_id', 'user_id']);
        });

        Schema::create('collection_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['collection_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_comments');
        Schema::dropIfExists('collection_follows');
        Schema::dropIfExists('collection_items');
        Schema::dropIfExists('collections');
    }
};
