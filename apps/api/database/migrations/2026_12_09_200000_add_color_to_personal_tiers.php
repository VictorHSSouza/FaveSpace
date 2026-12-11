<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cor escolhida pela pessoa para cada tier, de uma paleta fixa (`TierService::COLORS`). Nula
 * nos tiers existentes: a web usa a cor da posição na escala, como antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_tiers', function (Blueprint $table): void {
            $table->string('color', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('personal_tiers', function (Blueprint $table): void {
            $table->dropColumn('color');
        });
    }
};
