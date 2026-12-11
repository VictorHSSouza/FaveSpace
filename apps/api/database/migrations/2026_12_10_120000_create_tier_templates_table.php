<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modelos de tier list salvos pela pessoa: os tiers (nome, nota mínima e cor) na ordem da
 * escala, sem os itens. Valem para as três categorias.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tier_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->json('tiers');
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tier_templates');
    }
};
