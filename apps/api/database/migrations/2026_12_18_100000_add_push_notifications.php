<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notificações no aparelho: os aparelhos de cada pessoa, o que ela quer receber e quando cada
 * conversa avisou pela última vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            // SHA-256 do endereço: um aparelho pertence a uma pessoa por vez.
            $table->string('endpoint_hash', 64)->unique();
            $table->string('public_key', 120);
            $table->string('auth_token', 40);
            $table->string('device_name', 60)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamps();
            $table->index('user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            // Só o que a pessoa mudou; o resto vem do padrão em PushPreferences.
            $table->json('push_preferences')->nullable();
        });

        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->timestamp('last_pushed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversation_participants', fn (Blueprint $table) => $table->dropColumn('last_pushed_at'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('push_preferences'));
        Schema::dropIfExists('push_subscriptions');
    }
};
