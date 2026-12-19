<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso de citação sugerida (App\Notifications\QuoteReviewed). `notifications.character_quote_id`
 * liga o aviso à citação, para ele sumir com ela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->foreignId('character_quote_id')->nullable()->constrained()->nullOnDelete();
            $table->index('character_quote_id');
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropForeign(['character_quote_id']);
            $table->dropIndex(['character_quote_id']);
            $table->dropColumn('character_quote_id');
        });
    }
};
