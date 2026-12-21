<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Registro de acessos (Marco Civil, art. 15): fica 6 meses, mesmo depois que a conta é apagada,
     * por isso `user_id` não tem chave estrangeira.
     */
    public function up(): void
    {
        Schema::create('access_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('event', 30);
            $table->string('ip', 45)->nullable();
            $table->string('agent', 60)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'id']);
            $table->index('ip');
            $table->index('created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('password_changed_at')->nullable();
        });

        // Quem já tem conta definiu a senha ao criá-la. Nulo fica para quem nunca teve senha própria.
        DB::table('users')->update(['password_changed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_login_at', 'last_seen_at', 'password_changed_at']);
        });
        Schema::dropIfExists('access_logs');
    }
};
