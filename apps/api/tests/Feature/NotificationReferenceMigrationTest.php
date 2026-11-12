<?php

namespace Tests\Feature;

use App\Models\FranchiseList;
use App\Models\User;
use App\Notifications\ReviewActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationReferenceMigrationTest extends TestCase
{
    public function test_upgrade_preserva_json_e_converte_somente_referencias_conhecidas_existentes(): void
    {
        $previous = DB::getDefaultConnection();
        config(['database.connections.notification_upgrade' => array_merge(config('database.connections.sqlite'), ['database' => ':memory:', 'url' => null])]);
        DB::setDefaultConnection('notification_upgrade');
        $target = '2026_11_10_104636_add_social_references_to_notifications_table.php';
        try {
            $files = glob(database_path('migrations/*.php'));
            sort($files);
            foreach ($files as $file) {
                if (basename($file) === $target) {
                    break;
                }
                (require $file)->up();
            }
            $attributes = FranchiseList::factory()->make()->getAttributes();
            unset($attributes['visibility']);
            $listId = DB::table('franchise_lists')->insertGetId($attributes);
            $list = DB::table('franchise_lists')->find($listId);
            $review = (object) ['id' => DB::table('franchise_list_reviews')->insertGetId(['franchise_list_id' => $listId, 'review' => 'Legacy'])];
            $recipient = User::factory()->create();
            $data = ['review_kind' => 'franchise', 'review_id' => $review->id, 'actor_id' => $list->user_id, 'action' => 'like'];
            $base = ['notifiable_type' => User::class, 'notifiable_id' => $recipient->id, 'type' => ReviewActivity::class];
            $known = (string) Str::uuid();
            $missing = (string) Str::uuid();
            $unknown = (string) Str::uuid();
            DB::table('notifications')->insert([
                [...$base, 'id' => $known, 'data' => json_encode($data)],
                [...$base, 'id' => $missing, 'data' => json_encode([...$data, 'review_id' => 99999])],
                [...$base, 'id' => $unknown, 'type' => 'UnknownNotification', 'data' => json_encode($data)],
            ]);
            (require database_path('migrations/'.$target))->up();
            $this->assertDatabaseHas('notifications', ['id' => $known, 'social_kind' => 'review_like', 'franchise_list_review_id' => $review->id, 'actor_id' => $list->user_id]);
            $this->assertDatabaseHas('notifications', ['id' => $missing, 'franchise_list_review_id' => null]);
            $this->assertDatabaseHas('notifications', ['id' => $unknown, 'social_kind' => null]);
            $this->assertSame($data, json_decode(DB::table('notifications')->where('id', $known)->value('data'), true));
            DB::table('franchise_list_reviews')->where('id', $review->id)->delete();
            $this->assertDatabaseHas('notifications', ['id' => $known, 'franchise_list_review_id' => null]);
            $this->assertDatabaseCount('notifications', 3);
            $this->assertTrue(Schema::hasColumn('notifications', 'actor_id'));
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('notification_upgrade');
        }
    }
}
