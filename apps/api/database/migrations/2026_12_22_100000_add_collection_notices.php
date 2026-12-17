<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso de item novo numa coleção seguida. `notifications.collection_id` liga o aviso à coleção,
 * para ele sumir com ela, e `collection_follows.notified_at` guarda o último aviso, para não
 * passar de um a cada poucas horas por coleção (App\Services\CollectionNotices).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->foreignId('collection_id')->nullable()->constrained()->nullOnDelete();
            $table->index('collection_id');
        });
        Schema::table('collection_follows', function (Blueprint $table): void {
            $table->timestamp('notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('collection_follows', function (Blueprint $table): void {
            $table->dropColumn('notified_at');
        });
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropForeign(['collection_id']);
            $table->dropIndex(['collection_id']);
            $table->dropColumn('collection_id');
        });
    }
};
