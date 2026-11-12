<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'franchise_lists', 'franchise_list_reviews', 'anime_list_reviews', 'anime_videos'] as $table) {
            $default = $table === 'users' ? 'public' : 'private';
            DB::statement("ALTER TABLE {$table} ADD COLUMN visibility VARCHAR(20) NOT NULL DEFAULT '{$default}' CHECK (visibility IN ('public', 'friends', 'close_friends', 'private'))");
            if ($table !== 'users') {
                DB::table($table)->where('is_public', true)->update(['visibility' => 'public']);
            }
        }
        Schema::create('close_friend_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['owner_id', 'member_id']);
            $table->index(['member_id', 'accepted_at']);
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER close_friends_not_self_insert BEFORE INSERT ON close_friend_memberships WHEN NEW.owner_id = NEW.member_id BEGIN SELECT RAISE(ABORT, 'Close friends cannot include self'); END");
            DB::unprepared("CREATE TRIGGER close_friends_not_self_update BEFORE UPDATE ON close_friend_memberships WHEN NEW.owner_id = NEW.member_id BEGIN SELECT RAISE(ABORT, 'Close friends cannot include self'); END");
        } else {
            DB::statement('ALTER TABLE close_friend_memberships ADD CONSTRAINT close_friends_not_self CHECK (owner_id <> member_id)');
        }
        Schema::table('notifications', function (Blueprint $table): void {
            $table->foreignId('close_friend_membership_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Audience rollback can discard privacy settings and memberships. Restore a backup or use a forward migration.');
    }
};
