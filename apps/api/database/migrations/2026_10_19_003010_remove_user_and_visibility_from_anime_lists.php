<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anime_lists', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn(['user_id', 'favorite', 'is_public']);
        });
    }

    public function down(): void
    {
        Schema::table('anime_lists', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('franchise_list_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('favorite')->default(false)->after('score');
            $table->boolean('is_public')->default(false)->after('favorite');
        });
    }
};
