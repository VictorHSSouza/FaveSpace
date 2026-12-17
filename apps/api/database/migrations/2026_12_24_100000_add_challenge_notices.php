<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Avisos de desafio (App\Services\ChallengeNotices). `notifications.challenge_id` liga o aviso ao
 * desafio, para ele sumir com o desafio. Em `challenges`, cada data marca um aviso já enviado:
 * desafio novo, falta um dia e resultado. O que já passou fica marcado, para ninguém receber de
 * uma vez avisos de desafios antigos; os que seguem abertos ainda avisam do fim e do resultado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->foreignId('challenge_id')->nullable()->constrained()->nullOnDelete();
            $table->index('challenge_id');
        });
        Schema::table('challenges', function (Blueprint $table): void {
            $table->timestamp('announced_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('results_notified_at')->nullable();
        });
        DB::table('challenges')->update(['announced_at' => now()]);
        DB::table('challenges')->where(fn ($done) => $done->where('status', '<>', 'active')->orWhere('ends_at', '<=', now()->addDay()))
            ->update(['reminded_at' => now()]);
        DB::table('challenges')->where(fn ($done) => $done->where('status', '<>', 'active')->orWhere('ends_at', '<=', now()))
            ->update(['results_notified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('challenges', function (Blueprint $table): void {
            $table->dropColumn(['announced_at', 'reminded_at', 'results_notified_at']);
        });
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropForeign(['challenge_id']);
            $table->dropIndex(['challenge_id']);
            $table->dropColumn('challenge_id');
        });
    }
};
