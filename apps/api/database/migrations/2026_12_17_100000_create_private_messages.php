<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mensagens privadas entre duas pessoas: uma conversa por par, o estado de cada participante
 * (conversa normal, solicitação ou recusada), o que cada um já leu e as denúncias de mensagem.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // everyone | following | nobody: quem pode começar uma conversa.
            $table->string('message_privacy', 20)->default('everyone');
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_low_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_high_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->unique(['user_low_id', 'user_high_id']);
            $table->index(['created_by', 'created_at']);
        });

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // active | request | declined
            $table->string('state', 20)->default('active');
            $table->unsignedBigInteger('last_read_message_id')->nullable();
            $table->timestamps();
            $table->unique(['conversation_id', 'user_id']);
            $table->index(['user_id', 'state']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('body')->nullable();
            // Anexo por referência (anime, personagem, resenha ou tier list), lido com o acesso de quem lê.
            $table->string('attachment_type', 20)->nullable();
            $table->unsignedBigInteger('attachment_id')->nullable();
            $table->string('attachment_key', 20)->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });

        Schema::create('message_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('message_original_id');
            $table->string('reason', 1000);
            $table->string('status', 20)->default('open');
            // Cópia congelada da mensagem e das 10 anteriores: a moderação não lê a conversa.
            $table->json('context');
            $table->foreignId('moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['message_original_id', 'user_id']);
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_reports');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('conversations');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('message_privacy');
        });
    }
};
