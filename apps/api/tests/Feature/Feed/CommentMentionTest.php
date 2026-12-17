<?php

namespace Tests\Feature\Feed;

use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommentMentionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_a_mention_shows_the_name_and_notifies_the_person(): void
    {
        $author = $this->user();
        $writer = $this->user();
        $friend = $this->user(name: 'Marina Costa');
        $review = $this->reviewed($author);

        $comment = $this->actingAs($writer, 'sanctum')->postJson("/api/v1/reviews/franchise/{$review}/comments", ['body' => "Olha isso, <@{$friend->id}>!"])
            ->assertCreated()->json('data');

        $this->assertSame("Olha isso, <@{$friend->id}>!", $comment['body']);
        $this->assertSame([['id' => $friend->id, 'name' => 'Marina Costa', 'username' => $friend->username, 'avatar' => null]], $comment['mentions']);
        $this->assertSame([$friend->id], collect($this->getJson("/api/v1/reviews/franchise/{$review}/comments")->json('data.0.mentions'))->pluck('id')->all());

        $notice = $this->actingAs($friend, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->json('data.0');
        $this->assertSame('review_mention', $notice['kind']);
        $this->assertSame($writer->id, $notice['actor']['id']);
        $this->assertSame('Olha isso, @Marina Costa!', $notice['excerpt']);
        $this->assertSame(['kind' => 'franchise', 'id' => $review], $notice['review']);
        // A dona da resenha recebe "comentou", não "marcou".
        $this->assertSame(['review_comment'], $author->notifications()->pluck('social_kind')->all());
    }

    public function test_the_review_author_mentioned_gets_a_single_notice(): void
    {
        $author = $this->user();
        $review = $this->reviewed($author);

        $this->actingAs($this->user(), 'sanctum')->postJson("/api/v1/reviews/franchise/{$review}/comments", ['body' => "<@{$author->id}> concordo"])->assertCreated();

        $this->assertSame(['review_comment'], $author->notifications()->pluck('social_kind')->all());
    }

    public function test_people_who_cannot_read_the_review_or_are_blocked_get_nothing(): void
    {
        $author = $this->user();
        $writer = $this->user();
        $friend = $this->user();
        $friend->following()->attach($author->id);
        $author->following()->attach($friend->id);
        $writer->following()->attach($author->id);
        $author->following()->attach($writer->id);
        $outsider = $this->user();
        $blocked = $this->user();
        DB::table('user_blocks')->insert(['blocker_id' => $blocked->id, 'blocked_id' => $writer->id]);
        $review = $this->reviewed($author, 'friends');

        $comment = $this->actingAs($writer, 'sanctum')->postJson("/api/v1/reviews/franchise/{$review}/comments", [
            'body' => "<@{$friend->id}> <@{$outsider->id}> <@{$blocked->id}> <@999999>",
        ])->assertCreated()->json('data');

        $this->assertSame([$friend->id, $outsider->id], collect($comment['mentions'])->pluck('id')->all());
        $this->assertSame(1, $friend->notifications()->count());
        $this->assertSame(0, $outsider->notifications()->count());
        $this->assertSame(0, $blocked->notifications()->count());
    }

    public function test_at_most_five_people_per_comment(): void
    {
        $review = $this->reviewed($this->user());
        $body = collect(range(1, 6))->map(fn () => '<@'.$this->user()->id.'>')->implode(' ');

        $this->actingAs($this->user(), 'sanctum')->postJson("/api/v1/reviews/franchise/{$review}/comments", ['body' => $body])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_editing_notifies_only_the_people_added(): void
    {
        $writer = $this->user();
        $first = $this->user();
        $second = $this->user();
        $review = $this->reviewed($this->user());
        $id = $this->actingAs($writer, 'sanctum')->postJson("/api/v1/reviews/franchise/{$review}/comments", ['body' => "<@{$first->id}>"])->json('data.id');

        $this->patchJson("/api/v1/comments/{$id}", ['body' => "<@{$first->id}> e <@{$second->id}>"])->assertOk()
            ->assertJsonPath('data.mentions.1.id', $second->id);

        $this->assertSame(1, $first->notifications()->count());
        $this->assertSame(1, $second->notifications()->count());
    }

    public function test_suggestions_put_the_conversation_first_and_skip_who_cannot_read(): void
    {
        $author = $this->user(name: 'Zeca Autor');
        $viewer = $this->user();
        $followed = $this->user(name: 'Yara Seguida');
        $viewer->following()->attach($followed->id);
        $stranger = $this->user(name: 'Ana Qualquer');
        $closed = $this->user(name: 'Ana Fechada', visibility: 'private'); // Perfil fechado também lê resenha pública.
        $review = $this->reviewed($author);
        $blocked = $this->user(name: 'Ana Bloqueada');
        DB::table('user_blocks')->insert(['blocker_id' => $viewer->id, 'blocked_id' => $blocked->id]);

        $this->actingAs($viewer, 'sanctum');
        $this->assertSame([$followed->id, $author->id], collect($this->getJson("/api/v1/reviews/franchise/{$review}/mentions")->assertOk()->json('data'))->pluck('id')->all());
        $this->assertSame([$closed->id, $stranger->id], collect($this->getJson("/api/v1/reviews/franchise/{$review}/mentions?q=@ana")->json('data'))->pluck('id')->all());

        // Resenha só para amigos: quem não é amigo da autora fica fora.
        $friendsOnly = $this->reviewed($author, 'friends');
        $author->following()->attach($viewer->id);
        $viewer->following()->attach($author->id);
        $this->assertSame([$author->id], collect($this->getJson("/api/v1/reviews/franchise/{$friendsOnly}/mentions")->json('data'))->pluck('id')->all());
    }

    private function reviewed(User $user, string $visibility = 'public'): int
    {
        $list = FranchiseList::factory()->create(['user_id' => $user->id, 'visibility' => $visibility, 'is_public' => $visibility === 'public']);
        $list->reviews()->create(['review' => 'Uma resenha', 'visibility' => $visibility]);

        return $list->fresh()->currentReview->id;
    }

    private function user(string $name = '', string $visibility = 'public'): User
    {
        $user = User::factory()->create(array_filter(['email_verified_at' => now(), 'visibility' => $visibility, 'name' => $name]));
        $user->assignRole('user');

        return $user;
    }
}
