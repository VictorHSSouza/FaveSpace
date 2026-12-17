<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Excluir conta e baixar os dados.
 *
 * - `users.deletion_requested_at`: pedido de exclusão; a conta fica escondida (como suspensa) e é
 *   apagada de vez depois do prazo. Entrar de novo antes disso cancela.
 * - Conversas e mensagens ficam para quem continua: a pessoa excluída vira vazio (`nullOnDelete`)
 *   em vez de levar a conversa inteira junto.
 * - `account_exports`: pedidos de "baixar meus dados" e o arquivo gerado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('deletion_requested_at')->nullable()->index();
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropForeign(['user_low_id']);
            $table->dropForeign(['user_high_id']);
        });
        Schema::table('conversations', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_low_id')->nullable()->change();
            $table->unsignedBigInteger('user_high_id')->nullable()->change();
            $table->foreign('user_low_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('user_high_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('messages', function (Blueprint $table): void {
            $table->dropForeign(['sender_id']);
        });
        Schema::table('messages', function (Blueprint $table): void {
            $table->unsignedBigInteger('sender_id')->nullable()->change();
            $table->foreign('sender_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('account_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // pending | ready | failed | expired
            $table->string('status', 20)->default('pending');
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_exports');

        // Sem a pessoa do outro lado, a conversa e as mensagens não cabem nas regras antigas.
        DB::table('messages')->whereNull('sender_id')->delete();
        DB::table('conversations')->whereNull('user_low_id')->orWhereNull('user_high_id')->delete();

        Schema::table('messages', function (Blueprint $table): void {
            $table->dropForeign(['sender_id']);
        });
        Schema::table('messages', function (Blueprint $table): void {
            $table->unsignedBigInteger('sender_id')->nullable(false)->change();
            $table->foreign('sender_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropForeign(['user_low_id']);
            $table->dropForeign(['user_high_id']);
        });
        Schema::table('conversations', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_low_id')->nullable(false)->change();
            $table->unsignedBigInteger('user_high_id')->nullable(false)->change();
            $table->foreign('user_low_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('user_high_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['deletion_requested_at']);
            $table->dropColumn('deletion_requested_at');
        });
    }
};
