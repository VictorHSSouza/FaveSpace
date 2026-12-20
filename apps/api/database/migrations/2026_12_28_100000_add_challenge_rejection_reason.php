<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motivo da recusa de uma sugestão de desafio, escrito pela moderação. Vai também no aviso para
 * quem sugeriu (App\Notifications\ChallengeNotice, `data.reason`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenges', function (Blueprint $table): void {
            $table->string('rejection_reason', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('challenges', function (Blueprint $table): void {
            $table->dropColumn('rejection_reason');
        });
    }
};
