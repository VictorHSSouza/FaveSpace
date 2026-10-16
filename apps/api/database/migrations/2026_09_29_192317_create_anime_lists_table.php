<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('anime_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('anime_id')->constrained('animes')->onDelete('restrict');
            $table->unique(['user_id', 'anime_id']);
            $table->integer('progress')->default(0);
            $table->integer('score')->default(0)->max(10)->min(0)->nullable();
            $table->boolean('favorite')->default(false);
            $table->timestamps();
        });

        Schema::create('anime_list_status', function (Blueprint $table) {
            $table->id();
            $table->string('status');
            $table->timestamps();
        });

        Schema::table('anime_lists', function (Blueprint $table) {
            $table->foreignId('status_id')->constrained('anime_list_status')->onDelete('restrict');
        });

        Schema::create('anime_list_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anime_list_id')->constrained('anime_lists')->onDelete('cascade');
            $table->text('review');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anime_list_reviews');
        Schema::table('anime_lists', function (Blueprint $table) {
            $table->dropForeign(['status_id']);
        });
        Schema::dropIfExists('anime_list_status');
        Schema::dropIfExists('anime_lists');
    }
};
