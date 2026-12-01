<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audiência usada nos itens novos (biblioteca, personagens) quando o pedido não diz qual.
     * Nulo mantém o comportamento antigo: privado.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('default_visibility', 20)->nullable()->after('visibility');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('default_visibility');
        });
    }
};
