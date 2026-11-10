<?php

use App\Services\NotificationVisibility;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->string('social_kind', 30)->nullable();
            foreach (['actor_id' => 'users', 'franchise_list_review_id' => 'franchise_list_reviews', 'anime_list_review_id' => 'anime_list_reviews', 'review_comment_id' => 'review_comments', 'franchise_list_id' => 'franchise_lists'] as $column => $target) {
                $table->foreignId($column)->nullable()->constrained($target)->nullOnDelete();
            }
            $table->index(['notifiable_type', 'notifiable_id', 'created_at', 'id'], 'notifications_owner_created');
        });
        $resolver = new NotificationVisibility;
        DB::table('notifications')->orderBy('id')->chunkById(100, function ($rows) use ($resolver): void {
            foreach ($rows as $row) {
                $data = json_decode($row->data, true);
                if (is_array($data)) {
                    DB::table('notifications')->where('id', $row->id)->update($resolver->references($row->type, $data));
                }
            }
        });
    }

    public function down(): void
    {
        if (DB::table('notifications')->whereNotNull('social_kind')->exists()) {
            throw new LogicException('Rollback would remove social notification references. Use a forward migration or verified backup.');
        }
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_owner_created');
            foreach (['actor_id', 'franchise_list_review_id', 'anime_list_review_id', 'review_comment_id', 'franchise_list_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn('social_kind');
        });
    }
};
