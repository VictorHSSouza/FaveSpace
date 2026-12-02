<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Desafios do tipo "Melhor casal": cada pessoa monta um Top (até `max_picks`) e cada
 * escolha é um grupo de `group_size` personagens (1 = melhor X, 2 = casal, 3 = trio).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challenges', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('group_size')->default(1);
            $table->unsignedTinyInteger('max_picks')->default(5);
            // Só personagens dessas franquias; nulo = catálogo inteiro.
            $table->json('scope')->nullable();
            // suggested → active → closed; ou suggested → rejected.
            $table->string('status', 20)->default('suggested')->index();
            $table->boolean('featured')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('seed_key', 80)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('suggested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('challenge_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('visibility', 20)->default('public');
            $table->string('caption', 280)->nullable();
            $table->timestamps();
            $table->unique(['challenge_id', 'user_id']);
        });

        Schema::create('challenge_picks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            // Ids dos personagens em ordem crescente ("12-87"): A & B é o mesmo casal que B & A.
            $table->string('group_key', 60)->index();
            $table->timestamps();
            $table->unique(['challenge_entry_id', 'position']);
            $table->unique(['challenge_entry_id', 'group_key']);
        });

        Schema::create('challenge_pick_characters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_pick_id')->constrained()->cascadeOnDelete();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('slot');
            $table->unique(['challenge_pick_id', 'slot']);
            $table->unique(['challenge_pick_id', 'character_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('challenge_pick_characters');
        Schema::dropIfExists('challenge_picks');
        Schema::dropIfExists('challenge_entries');
        Schema::dropIfExists('challenges');
    }
};
