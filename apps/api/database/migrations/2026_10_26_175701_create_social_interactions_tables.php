<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['blocker_id', 'blocked_id']);
        });
        foreach (['franchise_list_reviews', 'anime_list_reviews'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->timestamp('hidden_at')->nullable());
        }
        Schema::create('review_comments', function (Blueprint $table) {
            $table->id();
            $table->morphs('review');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('review_comments')->cascadeOnDelete();
            $table->text('body');
            $table->boolean('contains_spoilers')->default(false);
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();
        });
        Schema::create('review_interactions', function (Blueprint $table) {
            $table->id();
            $table->morphs('review');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->timestamps();
            $table->unique(['review_type', 'review_id', 'user_id', 'kind'], 'review_interactions_unique');
        });
        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->morphs('target');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 1000);
            $table->string('status', 20)->default('open');
            $table->foreignId('moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
            $table->unique(['target_type', 'target_id', 'user_id'], 'content_reports_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_reports');
        Schema::dropIfExists('review_interactions');
        Schema::dropIfExists('review_comments');
        Schema::dropIfExists('user_blocks');
        foreach (['franchise_list_reviews', 'anime_list_reviews'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('hidden_at'));
        }
    }
};
