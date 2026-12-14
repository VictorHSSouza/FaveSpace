<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ordem dentro de cada tier: por padrão, maior nota primeiro (e, empatando, o que entrou antes na
 * biblioteca). Arrastar um item liga `custom_order` e o tier passa a seguir `tier_position`.
 * Todos os tiers existentes começam no padrão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_tiers', function (Blueprint $table): void {
            $table->boolean('custom_order')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('personal_tiers', function (Blueprint $table): void {
            $table->dropColumn('custom_order');
        });
    }
};
