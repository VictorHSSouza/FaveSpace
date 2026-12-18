<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Termos de uso e denúncia de perfil.
 *
 * - `users.terms_version` / `terms_accepted_at`: a versão aceita (config/legal.php). Contas que já
 *   existem ficam sem versão e aceitam no próximo acesso.
 * - `user_reports`: denúncias de um perfil (foto, nome, bio), com a cópia do perfil de quando foi
 *   denunciado, para a moderação ver o que a pessoa viu mesmo que ele mude depois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
        });

        Schema::create('user_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reported_user_id')->constrained('users')->cascadeOnDelete();
            // photo | name | bio | spam | other
            $table->string('category', 20);
            $table->string('reason', 1000)->nullable();
            $table->string('status', 20)->default('open');
            $table->json('snapshot');
            $table->foreignId('moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['reported_user_id', 'user_id']);
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_reports');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['terms_version', 'terms_accepted_at']);
        });
    }
};
