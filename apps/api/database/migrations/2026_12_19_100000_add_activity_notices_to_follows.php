<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sininho por pessoa: quem segue escolhe de quem quer ser avisado quando sai uma resenha ou um
 * anime é concluído. Começa desligado. `activity_notified_at` guarda o último aviso, para não
 * passar de um a cada poucas horas por pessoa (App\Services\FollowedActivity).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follows', function (Blueprint $table): void {
            $table->boolean('notify_activity')->default(false);
            $table->timestamp('activity_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('follows', function (Blueprint $table): void {
            $table->dropColumn(['notify_activity', 'activity_notified_at']);
        });
    }
};
