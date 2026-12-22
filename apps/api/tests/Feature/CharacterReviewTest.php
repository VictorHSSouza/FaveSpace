<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Character;
use App\Models\CharacterListReview;
use App\Models\CharacterQuote;
use App\Models\Franchise;
use App\Models\User;
use Database\Seeders\CharacterQuoteSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CharacterReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    private function user(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');

        return $u;
    }

    public function test_review_versioning_and_conflict_are_atomic_with_note_and_tier(): void
    {
        $u = $this->user();
        $this->actingAs($u, 'sanctum');
        $list = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'review' => 'First', 'expected_review_id' => null, 'visibility' => 'public'])->assertCreated()->json('data');
        $id = $list['id'];
        $old = $list['reviews'][0]['id'];
        $this->patchJson('/api/v1/character/lists/'.$id, ['review' => 'Second', 'expected_review_id' => $old, 'score' => 9])->assertOk()->assertJsonPath('data.reviews.0.version_number', 2);
        $this->patchJson('/api/v1/character/lists/'.$id, ['review' => 'Conflict', 'expected_review_id' => $old, 'score' => 1])->assertConflict();
        $this->getJson('/api/v1/character/lists')->assertOk()->assertJsonPath('data.0.score', 9)->assertJsonPath('data.0.tier.name', 'S');
        $current = CharacterListReview::where('review', 'Second')->firstOrFail();
        $this->patchJson('/api/v1/character/lists/'.$id, ['review' => null, 'expected_review_id' => $current->id])->assertOk()->assertJsonCount(1, 'data.reviews');
        $this->getJson('/api/v1/character/lists/'.$id.'/history/reviews')->assertOk()->assertJsonPath('total', 2);
        $this->deleteJson('/api/v1/character/lists/'.$id.'/reviews/'.$current->id)->assertOk();
        $this->getJson('/api/v1/character/lists')->assertOk()->assertJsonCount(0, 'data.0.reviews');
    }

    public function test_character_reviews_support_social_actions_notifications_and_preserved_reports(): void
    {
        $owner = $this->user();
        $viewer = $this->user();
        $this->actingAs($owner, 'sanctum');
        $list = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'review' => 'Opinion', 'expected_review_id' => null, 'visibility' => 'public'])->assertCreated()->json('data');
        $review = $list['reviews'][0]['id'];
        $url = '/api/v1/reviews/character/'.$review;
        $this->actingAs($viewer, 'sanctum')->getJson($url)->assertOk();
        foreach (['like', 'share', 'favorite'] as $action) {
            $this->postJson($url.'/'.$action)->assertOk();
        }
        $comment = $this->postJson($url.'/comments', ['body' => 'Comment'])->assertCreated()->json('data.id');
        $this->postJson($url.'/comments', ['body' => 'Reply', 'parent_id' => $comment])->assertCreated();
        $this->getJson('/api/v1/me/favorites/texts?type=character_review')->assertOk()->assertJsonCount(1, 'data');
        $report = $this->postJson($url.'/reports', ['reason' => 'Review report'])->assertCreated()->json('data.id');
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('total', 4);
        $this->deleteJson('/api/v1/character/lists/'.$list['id'])->assertOk();
        $this->assertDatabaseHas('content_reports', ['id' => $report, 'character_list_review_id' => null, 'original_target_type' => 'character_review', 'original_target_id' => $review]);
        $this->assertDatabaseCount('review_comments', 0);
        $this->assertDatabaseCount('review_interactions', 0);
    }

    public function test_privacy_transitions_and_feed_revalidate_character_review_access(): void
    {
        $owner = $this->user();
        $viewer = $this->user();
        $viewer->following()->attach($owner);
        $this->actingAs($owner, 'sanctum');
        $list = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'review' => 'Feed', 'expected_review_id' => null, 'visibility' => 'public'])->assertCreated()->json('data');
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed')->assertOk()->assertJsonPath('data.0.type', 'character_review_update');
        $this->actingAs($owner, 'sanctum')->putJson('/api/v1/profile/me', ['visibility' => 'private'])->assertOk();
        $this->assertDatabaseHas('character_lists', ['id' => $list['id'], 'visibility' => 'followers']);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/character/users/'.$owner->id.'/lists')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson('/api/v1/users/'.$owner->id.'/follow')->assertOk();
        $this->getJson('/api/v1/feed')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/reviews/character/'.$list['reviews'][0]['id'])->assertNotFound();
    }

    public function test_quote_seed_is_idempotent_and_preserves_admin_edits(): void
    {
        $this->seed(CharacterQuoteSeeder::class);
        $this->assertDatabaseCount('character_quotes', 0);
        $subaru = Character::factory()->create(['source' => 'anilist', 'external_id' => 88573]);
        $this->seed(CharacterQuoteSeeder::class);
        $this->seed(CharacterQuoteSeeder::class);
        $this->assertDatabaseCount('character_quotes', 2);
        $hell = CharacterQuote::where('seed_key', 'subaru-know-hell-pt-BR')->firstOrFail();
        $this->assertSame('Não se engane, eu conheço bem o inferno!', $hell->text);
        $this->assertSame($subaru->id, $hell->character_id);
        $quote = CharacterQuote::where('seed_key', 'subaru-protect-you-pt-BR')->firstOrFail();
        $this->assertSame("Então eu morro, se for para você viver.\nEu sofro, se for para você não sofrer.", $quote->text);
        $this->assertFalse($quote->is_spoiler);
        $quote->update(['text' => 'Edited']);
        $this->seed(CharacterQuoteSeeder::class);
        $this->assertSame('Edited', $quote->fresh()->text);
    }

    public function test_quote_administration_requires_permission_and_read_respects_provider(): void
    {
        $viewer = $this->user();
        $c = Character::factory()->create();
        $this->actingAs($viewer, 'sanctum')->postJson('/api/v1/moderation/character-quotes', ['character_id' => $c->id, 'text' => 'Quote'])->assertForbidden();
        $admin = $this->user();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'sanctum');
        $id = $this->postJson('/api/v1/moderation/character-quotes', ['character_id' => $c->id, 'text' => 'Quote'])->assertCreated()->json('data.id');
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/character/'.$c->id.'/quotes')->assertOk()->assertJsonPath('data.0.id', $id);
        config(['services.anime.provider' => 'anilist']);
        $this->getJson('/api/v1/character/'.$c->id.'/quotes')->assertNotFound();
    }

    public function test_quote_catalog_filters_before_pagination_and_keeps_filters_in_links(): void
    {
        $character = Character::factory()->create();
        $image = $character->characterImages()->create(['image_url' => 'https://example.test/character.jpg']);
        $this->freezeTime();
        $first = $character->quotes()->create(['text' => 'Take courage', 'language' => 'en']);
        for ($index = 0; $index < 25; $index++) {
            $character->quotes()->create(['text' => 'Take courage', 'language' => 'en']);
        }
        $character->quotes()->create(['text' => 'Take courage', 'language' => 'en', 'is_spoiler' => true]);
        $character->quotes()->create(['text' => 'Take courage', 'language' => 'pt-BR']);
        $character->quotes()->create(['text' => 'Different text', 'language' => 'en']);
        Character::factory()->create()->quotes()->create(['text' => 'Take courage', 'language' => 'en']);
        $this->actingAs($this->user(), 'sanctum');
        $url = '/api/v1/character/quotes?'.http_build_query([
            'character_id' => $character->id,
            'q' => 'COURAGE',
            'language' => 'en',
            'is_spoiler' => 'false',
        ]);

        $this->getJson($url)->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('total', 26);
        $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.character.name', $character->name)
            ->assertJsonPath('data.0.character.image', $image->image_url)
            ->assertJsonPath('prev_page_url', fn (string $link): bool => str_contains($link, 'is_spoiler=false'));
    }

    public function test_quote_reads_require_authentication_and_exclude_unavailable_characters(): void
    {
        $url = '/api/v1/character/quotes';
        $this->getJson($url)->assertUnauthorized();
        $this->getJson($url.'/random')->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson($url)->assertForbidden();

        $otherProvider = Character::factory()->create(['source' => 'anilist']);
        $otherProvider->quotes()->create(['text' => 'Unavailable', 'language' => 'en']);
        $adultOnly = Character::factory()->create();
        $adultOnly->animes()->attach(Anime::factory()->create(['is_adult' => true]), ['role' => 'SUPPORTING']);
        $adultOnly->quotes()->create(['text' => 'Unavailable', 'language' => 'en']);
        $available = Character::factory()->create()->quotes()->create(['text' => 'Available', 'language' => 'en']);
        Character::factory()->create()->quotes()->create(['text' => 'Available too', 'language' => 'pt-BR']);

        $this->actingAs($this->user(), 'sanctum');
        $this->getJson($url.'?language=en')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $available->id);
        $this->getJson($url.'/random?language=en')->assertOk()->assertJsonPath('data.id', $available->id)
            ->assertJsonPath('data.character.image', null);
        $this->getJson($url.'/random?character_id='.$otherProvider->id)->assertNotFound();
        $this->getJson($url.'/random?is_spoiler=maybe')->assertUnprocessable()->assertJsonValidationErrors('is_spoiler');
    }

    public function test_quotes_and_characters_report_the_franchise_the_character_comes_from(): void
    {
        $older = Franchise::factory()->create(['title' => 'Older Show']);
        $main = Franchise::factory()->create(['title' => 'Main Show']);
        $lead = Character::factory()->create();
        $lead->animes()->attach(Anime::factory()->create(['franchise_id' => $older->id, 'start_date' => '2001-01-01']), ['role' => 'SUPPORTING']);
        $lead->animes()->attach(Anime::factory()->create(['franchise_id' => $main->id, 'start_date' => '2010-01-01']), ['role' => 'MAIN']);
        $guest = Character::factory()->create();
        $guest->animes()->attach(Anime::factory()->create(['franchise_id' => $main->id, 'start_date' => '2010-01-01']), ['role' => 'SUPPORTING']);
        $guest->animes()->attach(Anime::factory()->create(['franchise_id' => $older->id, 'start_date' => '2001-01-01']), ['role' => 'SUPPORTING']);
        $main->forceFill(['title_english' => 'Main Show EN'])->saveQuietly();
        $lead->quotes()->create(['text' => 'Lead line', 'language' => 'en']);
        $unknown = Character::factory()->create();
        $unknown->quotes()->create(['text' => 'No origin', 'language' => 'pt-BR']);

        $this->actingAs($this->user(), 'sanctum');
        $this->getJson('/api/v1/character/quotes/random?language=en')->assertOk()
            ->assertJsonPath('data.character.origin_franchise_id', $main->id)
            ->assertJsonPath('data.character.origin_title', 'Main Show')
            ->assertJsonPath('data.character.origin_title_english', 'Main Show EN');
        $this->getJson('/api/v1/character/quotes?language=pt-BR')->assertOk()->assertJsonPath('data.0.character.origin_title', null);
        $this->getJson("/api/v1/character/{$guest->id}")->assertOk()->assertJsonPath('data.origin_title', 'Older Show');
    }

    public function test_a_promotional_video_is_not_the_origin_even_when_it_came_first(): void
    {
        $promo = Franchise::factory()->create(['title' => 'Show PV']);
        $show = Franchise::factory()->create(['title' => 'Show']);
        $crossover = Franchise::factory()->create(['title' => 'Crossover']);
        $lead = Character::factory()->create();
        foreach ([[$promo, '2018-12-03', 8000], [$show, '2020-10-03', 400000], [$crossover, '2022-01-01', 900000]] as [$franchise, $date, $popularity]) {
            $lead->animes()->attach(Anime::factory()->create(['franchise_id' => $franchise->id, 'start_date' => $date, 'popularity' => $popularity]), ['role' => 'MAIN']);
        }

        $this->actingAs($this->user(), 'sanctum');
        $this->getJson("/api/v1/character/{$lead->id}")->assertOk()
            ->assertJsonPath('data.origin_franchise_id', $show->id)
            ->assertJsonPath('data.origin_title', 'Show');
    }

    public function test_historical_versions_and_saved_texts_respect_visibility_changes_and_moderation(): void
    {
        $owner = $this->user();
        $viewer = $this->user();
        $viewer->following()->attach($owner);
        $this->actingAs($owner, 'sanctum');
        $list = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'visibility' => 'public', 'review' => 'Old', 'expected_review_id' => null])->assertCreated()->json('data');
        $old = $list['reviews'][0]['id'];
        $current = $this->patchJson('/api/v1/character/lists/'.$list['id'], ['review' => 'New', 'expected_review_id' => $old, 'history_visibility' => 'private'])->assertOk()->json('data.reviews.0.id');
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/reviews/character/'.$old)->assertNotFound();
        $this->postJson('/api/v1/reviews/character/'.$current.'/favorite')->assertOk();
        $this->getJson('/api/v1/me/favorites/texts')->assertOk()->assertJsonCount(1, 'data');
        $report = $this->postJson('/api/v1/reviews/character/'.$current.'/reports', ['reason' => 'Test report'])->assertCreated()->json('data.id');
        $owner->assignRole('admin');
        $this->actingAs($owner, 'sanctum')->patchJson('/api/v1/moderation/reports/'.$report, ['status' => 'resolved', 'action' => 'hide', 'reason' => 'Test moderation'])->assertOk();
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/me/favorites/texts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/feed')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_optional_entry_writes_enforce_verification_and_duplicate_and_adult_restrictions(): void
    {
        $owner = $this->user();
        $c = Character::factory()->create();
        $this->actingAs($owner, 'sanctum');
        $this->postJson('/api/v1/character/lists', ['character_id' => $c->id])->assertCreated();
        $this->postJson('/api/v1/character/lists', ['character_id' => $c->id])->assertUnprocessable();
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id])->assertForbidden();
        $this->getJson('/api/v1/character/lists')->assertForbidden();
    }

    public function test_character_library_paginates_and_does_not_add_queries_per_item(): void
    {
        $owner = $this->user();
        $this->actingAs($owner, 'sanctum');
        $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => 9])->assertCreated();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/character/lists?sort=tier')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        foreach (range(1, 25) as $i) {
            $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => 9])->assertCreated();
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/character/lists?sort=tier')->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 26);
        $this->assertLessThanOrEqual($count + 1, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->getJson('/api/v1/character/lists?sort=tier&page=2')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_social_database_constraints_reject_missing_multiple_and_invalid_character_targets(): void
    {
        $owner = $this->user();
        $this->actingAs($owner, 'sanctum');
        $data = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'review' => 'Integrity', 'expected_review_id' => null])->assertCreated()->json('data');
        $id = $data['reviews'][0]['id'];
        foreach ([
            ['user_id' => $owner->id, 'kind' => 'like'],
            ['user_id' => $owner->id, 'kind' => 'invalid', 'character_list_review_id' => $id],
            ['user_id' => $owner->id, 'kind' => 'like', 'character_list_review_id' => 999999],
        ] as $bad) {
            try {
                DB::transaction(fn () => DB::table('review_interactions')->insert($bad));
                $this->fail('Invalid interaction must be rejected.');
            } catch (QueryException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $this->postJson('/api/v1/reviews/character/'.$id.'/like')->assertOk();
        try {
            DB::transaction(fn () => DB::table('review_interactions')->insert(['user_id' => $owner->id, 'kind' => 'like', 'character_list_review_id' => $id]));
            $this->fail('Duplicate interaction must be rejected.');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
    }
}
