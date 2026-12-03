<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Citações vindas da comunidade: quem sugeriu, a fila de aprovação (as que já existem
 * continuam aprovadas) e as curtidas.
 */
return new class extends Migration
{
    public function up(): void
    {
        // No SQLite, uma chave estrangeira nova reconstrói a tabela e esbarra no índice único
        // criado junto com `seed_key`; lá a coluna fica só indexada.
        $sqlite = DB::getDriverName() === 'sqlite';
        Schema::table('character_quotes', function (Blueprint $table) use ($sqlite) {
            $table->string('status', 20)->default('approved')->index();
            $table->unsignedBigInteger('submitted_by')->nullable()->index();
            $table->timestamp('reviewed_at')->nullable();
            if (! $sqlite) {
                $table->foreign('submitted_by')->references('id')->on('users')->nullOnDelete();
            }
        });

        Schema::create('quote_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['character_quote_id', 'user_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_likes');
        $sqlite = DB::getDriverName() === 'sqlite';
        Schema::table('character_quotes', function (Blueprint $table) use ($sqlite) {
            if (! $sqlite) {
                $table->dropForeign(['submitted_by']);
            }
            $table->dropIndex(['submitted_by']);
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'submitted_by', 'reviewed_at']);
        });
    }
};
