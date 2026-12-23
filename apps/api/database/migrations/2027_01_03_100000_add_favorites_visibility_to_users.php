<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quem vê a coleção automática "Favoritos". Começa em "só eu": o que já foi marcado com o
     * coração não aparece para ninguém até o dono escolher.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('favorites_visibility', 20)->default('private');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('favorites_visibility');
        });
    }
};
