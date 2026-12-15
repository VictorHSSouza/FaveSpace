<?php

namespace Tests\Feature\Feed;

use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReviewPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_a_public_review_comes_with_the_anime_score_and_author(): void
    {
        $author = $this->user();
        $list = $this->reviewed($author, 'Texto completo da resenha');
        $list->update(['score' => 8.5]);
        $review = $list->currentReview;

        $data = $this->actingAs($this->user(), 'sanctum')->getJson("/api/v1/reviews/franchise/{$review->id}?with=entry")->assertOk()->json('data');

        $this->assertSame('Texto completo da resenha', $data['review']);
        $this->assertSame($author->username, $data['user']['username']);
        $this->assertSame($list->id, $data['entry']['id']);
        $this->assertSame('franchise_list_update', $data['entry']['type']);
        $this->assertEquals(8.5, $data['entry']['score']);
        $this->assertSame($list->franchise->title, $data['entry']['franchise']['title']);
    }

    public function test_private_hidden_and_blocked_reviews_are_unavailable(): void
    {
        $viewer = $this->user();
        $private = $this->reviewed($this->user(), 'Só eu', reviewVisibility: 'private')->currentReview;
        $closed = $this->reviewed($this->user(visibility: 'private'), 'Perfil fechado')->currentReview;
        $hidden = $this->reviewed($this->user(), 'Escondida')->currentReview;
        $hidden->forceFill(['hidden_at' => now()])->save();
        $blocker = $this->user();
        $blocked = $this->reviewed($blocker, 'Bloqueado')->currentReview;
        DB::table('user_blocks')->insert(['blocker_id' => $blocker->id, 'blocked_id' => $viewer->id]);

        foreach ([$private, $closed, $hidden, $blocked] as $review) {
            $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/reviews/franchise/{$review->id}")->assertNotFound();
        }
    }

    public function test_an_older_version_has_no_entry(): void
    {
        $author = $this->user();
        $list = $this->reviewed($author, 'Primeira versão');
        $old = $list->currentReview;
        $list->reviews()->create(['review' => 'Segunda versão', 'visibility' => 'public']);

        $data = $this->actingAs($author, 'sanctum')->getJson("/api/v1/reviews/franchise/{$old->id}?with=entry")->assertOk()->json('data');

        $this->assertSame('Primeira versão', $data['review']);
        $this->assertNull($data['entry']);
        $current = $list->fresh()->currentReview;
        $this->assertSame($list->id, $this->getJson("/api/v1/reviews/franchise/{$current->id}?with=entry")->json('data.entry.id'));
    }

    private function reviewed(User $user, string $text, string $reviewVisibility = 'public', string $visibility = 'public'): FranchiseList
    {
        $list = FranchiseList::factory()->create(['user_id' => $user->id, 'visibility' => $visibility, 'is_public' => $visibility === 'public']);
        $list->reviews()->create(['review' => $text, 'visibility' => $reviewVisibility]);

        return $list->fresh();
    }

    private function user(string $visibility = 'public'): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'visibility' => $visibility]);
        $user->assignRole('user');

        return $user;
    }
}
