<?php

namespace Tests\Feature\Messages;

use App\Models\Anime;
use App\Models\Character;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessageAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $bia;

    private int $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        [$this->ana, $this->bia] = [$this->user(), $this->user()];
        $this->bia->following()->attach($this->ana->id);
        $this->conversation = $this->actingAs($this->ana, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $this->bia->id])->json('data.id');
    }

    public function test_an_anime_and_a_character_become_cards(): void
    {
        $franchise = Franchise::factory()->create(['title' => 'Frieren']);
        $character = Character::factory()->create(['name' => 'Fern']);

        $this->send(['attachment' => ['type' => 'franchise', 'id' => $franchise->id]])->assertCreated()
            ->assertJsonPath('data.body', null)->assertJsonPath('data.attachment.title', 'Frieren');
        $this->send(['body' => 'Olha ela', 'attachment' => ['type' => 'character', 'id' => $character->id]])->assertCreated();

        $messages = $this->read();
        $this->assertSame(['franchise', 'character'], collect($messages)->pluck('attachment.type')->all());
        $this->assertSame('Fern', $messages[1]['attachment']['name']);
        $this->assertSame('character', $this->actingAs($this->bia, 'sanctum')->getJson('/api/v1/conversations')->json('data.0.last_message.attachment_type'));
    }

    public function test_adult_anime_cannot_be_sent_and_turn_unavailable(): void
    {
        $adult = Franchise::factory()->create();
        Anime::factory()->create(['franchise_id' => $adult->id, 'source' => $adult->source, 'is_adult' => true]);
        $this->send(['attachment' => ['type' => 'franchise', 'id' => $adult->id]])->assertUnprocessable();

        $later = Franchise::factory()->create();
        $this->send(['attachment' => ['type' => 'franchise', 'id' => $later->id]])->assertCreated();
        Anime::factory()->create(['franchise_id' => $later->id, 'source' => $later->source, 'is_adult' => true]);
        $this->assertFalse($this->read()[0]['attachment']['available']);
    }

    public function test_a_review_shows_only_to_people_who_can_read_it(): void
    {
        $public = $this->reviewed($this->ana, 'Vale cada episódio');
        $private = $this->reviewed($this->ana, 'Só para mim', 'private');

        $this->send(['attachment' => ['type' => 'review', 'kind' => 'franchise', 'id' => $public]])->assertCreated();
        $this->send(['attachment' => ['type' => 'review', 'kind' => 'franchise', 'id' => $private]])->assertCreated();

        $cards = collect($this->read())->pluck('attachment');
        $this->assertSame('Vale cada episódio', $cards[0]['excerpt']);
        $this->assertSame($this->ana->id, $cards[0]['author']['id']);
        $this->assertSame(['type' => 'review', 'available' => false], $cards[1]);

        // Quem envia não pode mandar o que não vê.
        $others = $this->reviewed($this->user(), 'De outra pessoa', 'private');
        $this->send(['attachment' => ['type' => 'review', 'kind' => 'franchise', 'id' => $others]])->assertUnprocessable()->assertJsonValidationErrors('attachment');
        $this->send(['attachment' => ['type' => 'review', 'id' => $public]])->assertUnprocessable()->assertJsonValidationErrors('attachment.kind');
    }

    public function test_favorites_follow_the_audience_the_owner_chose(): void
    {
        $favorites = ['attachment' => ['type' => 'favorites', 'id' => $this->ana->id]];
        $this->ana->forceFill(['favorites_visibility' => 'public'])->save();
        $this->send($favorites)->assertCreated();
        $this->assertSame($this->ana->id, $this->read()[0]['attachment']['owner']['id']);

        $this->ana->forceFill(['favorites_visibility' => 'private'])->save();
        $this->assertSame(['type' => 'favorites', 'available' => false], $this->read()[0]['attachment']);
        $this->send(['attachment' => ['type' => 'favorites', 'id' => $this->user()->id]])->assertUnprocessable();
    }

    public function test_making_it_private_later_hides_the_card(): void
    {
        $review = $this->reviewed($this->ana, 'Mudei de ideia');
        $this->send(['attachment' => ['type' => 'review', 'kind' => 'franchise', 'id' => $review]])->assertCreated();
        $this->assertTrue($this->read()[0]['attachment']['available']);

        FranchiseList::where('user_id', $this->ana->id)->update(['visibility' => 'private', 'is_public' => false]);

        $this->assertFalse($this->read()[0]['attachment']['available']);
    }

    public function test_a_tier_list_follows_the_profile_privacy(): void
    {
        $this->send(['attachment' => ['type' => 'tiers', 'kind' => 'franchise', 'id' => $this->ana->id]])->assertCreated();
        $this->assertSame($this->ana->id, $this->read()[0]['attachment']['owner']['id']);

        // Perfil fechado: quem segue continua vendo; quem deixa de seguir, não.
        $this->ana->forceFill(['visibility' => 'private'])->save();
        $this->assertTrue($this->read()[0]['attachment']['available']);
        $this->bia->following()->detach($this->ana->id);
        $this->assertFalse($this->read()[0]['attachment']['available']);
    }

    public function test_deleting_removes_the_attachment(): void
    {
        $franchise = Franchise::factory()->create();
        $id = $this->send(['attachment' => ['type' => 'franchise', 'id' => $franchise->id]])->json('data.id');
        $this->actingAs($this->ana, 'sanctum')->deleteJson("/api/v1/messages/{$id}")->assertOk();

        $this->assertNull($this->read()[0]['attachment']);
        $this->send([])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    private function send(array $payload)
    {
        return $this->actingAs($this->ana, 'sanctum')->postJson("/api/v1/conversations/{$this->conversation}/messages", $payload);
    }

    private function read(): array
    {
        return $this->actingAs($this->bia, 'sanctum')->getJson("/api/v1/conversations/{$this->conversation}/messages")->assertOk()->json('data');
    }

    private function reviewed(User $user, string $text, string $visibility = 'public'): int
    {
        $list = FranchiseList::factory()->create(['user_id' => $user->id, 'visibility' => $visibility, 'is_public' => $visibility === 'public']);
        $list->reviews()->create(['review' => $text, 'visibility' => $visibility]);

        return $list->fresh()->currentReview->id;
    }

    private function user(): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'created_at' => now()->subWeek(), 'visibility' => 'public']);
        $user->assignRole('user');

        return $user;
    }
}
