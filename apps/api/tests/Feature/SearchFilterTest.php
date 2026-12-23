<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\Character;
use App\Models\CharacterList;
use App\Models\CharacterNickname;
use App\Models\FranchiseList;
use App\Models\Genre;
use App\Models\Studio;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SearchFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_catalog_lists_and_search_share_filters_literal_text_and_case_insensitivity(): void
    {
        $viewer = $this->viewer();
        $anime = Anime::factory()->create(['title' => 'Hero 100%_! Saga', 'score' => 8.5, 'season_year' => 2024, 'type' => 'TV', 'episodes' => 12]);
        Anime::factory()->create(['title' => 'Hero 100abc Saga', 'score' => 8.5]);
        $filters = http_build_query(['q' => '  HERO 100%_!  ', 'year_from' => 2024, 'year_to' => 2024, 'score_min' => 8, 'score_max' => 9, 'episodes_max' => 12, 'type' => 'TV']);
        $this->actingAs($viewer, 'sanctum');
        foreach (['anime', 'anime/all', 'anime/search'] as $path) {
            $this->getJson('/api/v1/'.$path.'?'.$filters)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $anime->id);
        }
        $this->getJson('/api/v1/anime?q=Hero&title=does-not-match')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_character_search_and_details_include_the_registered_image(): void
    {
        $character = Character::factory()->create(['name' => 'Portrait Test']);
        $image = $character->characterImages()->create(['image_url' => 'https://example.test/portrait.jpg']);
        $this->actingAs($this->viewer(), 'sanctum');

        $this->getJson('/api/v1/character/search?q=Portrait')->assertOk()
            ->assertJsonPath('data.0.image', $image->image_url);
        $this->getJson('/api/v1/character/'.$character->id)->assertOk()
            ->assertJsonPath('data.image', $image->image_url);
    }

    public function test_random_anime_requires_a_registered_image_from_the_active_catalog(): void
    {
        $url = '/api/v1/anime/random';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->viewer(), 'sanctum');

        $image = ['type' => 'cover', 'image_url' => 'https://example.test/cover.jpg'];
        Anime::factory()->create();
        Anime::factory()->create()->images()->create(['type' => 'cover', 'image_url' => '  ']);
        Anime::factory()->create(['is_adult' => true])->images()->create($image);
        Anime::factory()->create(['source' => 'anilist'])->images()->create($image);

        $this->getJson($url)->assertNotFound();

        $anime = Anime::factory()->create();
        $anime->images()->create($image);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.id', $anime->id)
            ->assertJsonPath('data.image', $image['image_url']);
    }

    public function test_franchise_aggregates_drive_filters_and_sorting_instead_of_one_season(): void
    {
        $viewer = $this->viewer();
        $root = Anime::factory()->create(['title' => 'Series', 'score' => 10, 'episodes' => 12, 'season_year' => 2010, 'start_date' => '2010-01-01', 'popularity' => 20]);
        Anime::factory()->create(['title' => 'Other season', 'franchise_id' => $root->franchise_id, 'score' => 6, 'episodes' => 24, 'season_year' => 2024, 'start_date' => '2024-01-01', 'popularity' => 40]);
        $other = Anime::factory()->create(['title' => 'Another series', 'score' => 9, 'episodes' => 12, 'season_year' => 2024]);
        $this->actingAs($viewer, 'sanctum');
        foreach (['anime/franchises', 'anime/franchises/search'] as $path) {
            $this->getJson('/api/v1/'.$path.'?score_min=7.9&score_max=8.1&episodes_min=36&episodes_max=36&seasons_min=2&seasons_max=2&year=2010')
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $root->franchise_id)
                ->assertJsonPath('data.0.score_average', 8)->assertJsonPath('data.0.episodes_total', 36);
        }
        $this->getJson('/api/v1/anime/franchises?score_min=9&sort=score&order=desc')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->franchise_id);
        $this->getJson('/api/v1/anime/franchises?sort=episodes&order=desc')->assertOk()->assertJsonPath('data.0.id', $root->franchise_id);
        $this->getJson('/api/v1/anime/franchises?seasons_max=1')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_franchise_categories_must_match_the_same_season(): void
    {
        $viewer = $this->viewer();
        $root = Anime::factory()->create(['type' => 'TV', 'season' => 'WINTER']);
        Anime::factory()->create(['franchise_id' => $root->franchise_id, 'type' => 'MOVIE', 'season' => 'SUMMER']);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/anime/franchises?type=TV&season=SUMMER')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_relational_ids_and_legacy_names_are_applied_to_anime_and_franchises(): void
    {
        $viewer = $this->viewer();
        $anime = Anime::factory()->create();
        $genre = Genre::create(['source' => 'jikan', 'external_id' => 501, 'name' => 'Adventure', 'slug' => 'adventure']);
        $tag = Tag::create(['source' => 'jikan', 'external_id' => 501, 'name' => 'Voyage', 'is_adult' => false]);
        $studio = Studio::create(['source' => 'jikan', 'external_id' => 501, 'name' => 'Studio Test']);
        $anime->genres()->attach($genre);
        $anime->tags()->attach($tag);
        $anime->studios()->attach($studio);
        Anime::factory()->create();
        $this->actingAs($viewer, 'sanctum');
        foreach (['anime', 'anime/franchises'] as $path) {
            $this->getJson('/api/v1/'.$path.'?'.http_build_query(['genre_ids' => [$genre->id], 'tag_ids' => [$tag->id], 'studio_ids' => [$studio->id]]))->assertOk()->assertJsonCount(1, 'data');
            $this->getJson('/api/v1/'.$path.'?genres=Adventure&tags=Voyage&studios=Studio')->assertOk()->assertJsonCount(1, 'data');
            $this->getJson('/api/v1/'.$path.'?genre_ids[]=999999')->assertOk()->assertJsonPath('meta.total', 0);
        }
        $extra = Genre::create(['source' => 'jikan', 'external_id' => 502, 'name' => 'Drama', 'slug' => 'drama']);
        $this->getJson('/api/v1/anime?'.http_build_query(['genre_ids' => [$genre->id, $extra->id]]))->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_character_filters_use_accessible_anime_links_and_nicknames(): void
    {
        $viewer = $this->viewer();
        $anime = Anime::factory()->create();
        $character = Character::factory()->create(['name' => 'Captain', 'gender' => 'Male', 'age' => '19', 'blood_type' => 'O', 'favourites' => 200]);
        CharacterNickname::create(['character_id' => $character->id, 'nickname' => 'Ocean Hero']);
        $character->animes()->attach($anime, ['role' => 'MAIN']);
        $filters = ['q' => 'ocean hero', 'gender' => 'Male', 'age' => '19', 'blood_type' => 'O', 'favourites_min' => 200, 'favourites_max' => 200, 'franchise_id' => $anime->franchise_id, 'anime_id' => $anime->id, 'role' => 'MAIN'];
        $this->actingAs($viewer, 'sanctum');
        foreach (['character', 'character/search'] as $path) {
            $this->getJson('/api/v1/'.$path.'?'.http_build_query($filters))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $character->id);
        }
        $adult = Anime::factory()->create(['is_adult' => true]);
        $character->animes()->attach($adult, ['role' => 'SUPPORTING']);
        $this->getJson('/api/v1/character?anime_id='.$adult->id)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/character?anime_id=999999')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_library_filters_use_effective_score_and_do_not_trim_embedded_seasons(): void
    {
        $viewer = $this->viewer();
        $this->seed(AnimeListStatusSeeder::class);
        $status = AnimeListStatus::where('status', 'Watching')->firstOrFail();
        $list = FranchiseList::factory()->create(['user_id' => $viewer->id, 'favorite' => true, 'status_id' => $status->id]);
        $first = Anime::findOrFail($list->franchise->representative_anime_id);
        $first->update(['title' => 'Root']);
        $second = Anime::factory()->create(['franchise_id' => $list->franchise_id, 'title' => 'Special Season']);
        $list->seasons()->create(['anime_id' => $first->id, 'score' => 7]);
        $list->seasons()->create(['anime_id' => $second->id, 'score' => 9]);
        FranchiseList::factory()->create(['user_id' => $viewer->id, 'score' => 2]);
        $query = http_build_query(['q' => 'special season', 'status_id' => $status->id, 'favorite' => 1, 'visibility' => 'private', 'score_min' => 8, 'score_max' => 8]);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/anime/lists?'.$query)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $list->id)->assertJsonPath('data.0.score', 8)->assertJsonCount(2, 'data.0.seasons');
        $list->update(['score' => 4]);
        $this->getJson('/api/v1/anime/lists?'.$query)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/anime/lists?status_id=none')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_flat_season_library_spans_lists_and_applies_parent_privacy(): void
    {
        $viewer = $this->viewer();
        $owner = $this->viewer();
        $public = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $private = FranchiseList::factory()->create(['user_id' => $owner->id]);
        foreach ([$public, $private] as $list) {
            $list->seasons()->create(['anime_id' => $list->franchise->representative_anime_id, 'score' => 9]);
        }
        $genre = Genre::create(['source' => 'jikan', 'external_id' => 501, 'name' => 'Adventure', 'slug' => 'adventure']);
        Anime::findOrFail($public->franchise->representative_anime_id)->genres()->attach($genre);

        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/anime/users/'.$owner->id.'/lists/seasons?score_min=8&status_id=none')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.franchise_list_id', $public->id)
            ->assertJsonPath('data.0.anime.genres.0.name', 'Adventure');
        $this->getJson('/api/v1/anime/users/'.$owner->id.'/lists')->assertOk()
            ->assertJsonPath('data.0.franchise.genres.0.name', 'Adventure')
            ->assertJsonPath('data.0.seasons.0.anime.genres.0.name', 'Adventure');
        $this->getJson('/api/v1/anime/users/'.$owner->id.'/lists/seasons?franchise_list_id='.$private->id)->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/anime/lists/seasons?score_min=8')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/anime/lists/seasons?franchise_list_id='.$private->id.'&anime_id='.$private->franchise->representative_anime_id.'&franchise_id='.$private->franchise_id)
            ->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($viewer, 'sanctum')->postJson('/api/v1/users/'.$owner->id.'/block')->assertOk();
        $this->getJson('/api/v1/anime/users/'.$owner->id.'/lists/seasons')->assertNotFound();
    }

    public function test_private_profile_follow_revocation_hides_library_rows_and_totals(): void
    {
        $viewer = $this->viewer();
        $owner = $this->viewer();
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $list->seasons()->create(['anime_id' => $list->franchise->representative_anime_id]);
        $viewer->following()->attach($owner);
        $this->actingAs($owner, 'sanctum')->putJson('/api/v1/profile/me', ['visibility' => 'private'])->assertOk();
        $this->actingAs($viewer, 'sanctum');
        foreach (['lists', 'lists/seasons'] as $kind) {
            $this->getJson('/api/v1/anime/users/'.$owner->id.'/'.$kind)->assertOk()->assertJsonPath('meta.total', 1);
        }
        $this->deleteJson('/api/v1/users/'.$owner->id.'/follow')->assertOk();
        foreach (['lists', 'lists/seasons'] as $kind) {
            $this->getJson('/api/v1/anime/users/'.$owner->id.'/'.$kind)->assertOk()->assertJsonPath('meta.total', 0);
        }
    }

    public function test_options_are_distinct_and_exclude_adult_and_inactive_provider_data(): void
    {
        $viewer = $this->viewer();
        Anime::factory()->count(2)->create(['type' => 'TV', 'status' => 'FINISHED', 'season' => 'WINTER', 'season_year' => 2020]);
        Anime::factory()->create(['type' => 'ADULT_ONLY', 'is_adult' => true, 'season_year' => 1990]);
        Anime::factory()->create(['type' => 'OTHER_PROVIDER', 'source' => 'anilist', 'season_year' => 1991]);
        $this->actingAs($viewer, 'sanctum');
        foreach (['anime/filters', 'anime/franchises/filters'] as $path) {
            $this->getJson('/api/v1/'.$path)->assertOk()->assertExactJsonStructure(['data' => ['types', 'statuses', 'seasons', 'years', 'sorts']])
                ->assertJsonCount(1, 'data.types')->assertJsonPath('data.types.0.value', 'TV')->assertJsonCount(1, 'data.years')->assertJsonPath('data.years.0.value', 2020);
        }
        $this->seed(AnimeListStatusSeeder::class);
        $this->getJson('/api/v1/anime/lists/filters')->assertOk()->assertJsonCount(5, 'data.statuses')->assertJsonCount(5, 'data.visibilities');
        $character = Character::factory()->create(['gender' => 'Male', 'age' => '18', 'blood_type' => 'A']);
        $character->animes()->attach(Anime::where('type', 'TV')->first(), ['role' => 'MAIN']);
        $this->getJson('/api/v1/character/filters')->assertOk()->assertJsonPath('data.genders.0.value', 'Male')->assertJsonPath('data.roles.0.value', 'MAIN');
    }

    public function test_relational_options_exclude_unlinked_hidden_and_adult_tags_and_support_search(): void
    {
        $viewer = $this->viewer();
        $anime = Anime::factory()->create();
        $adult = Anime::factory()->create(['is_adult' => true]);
        $tag = Tag::create(['source' => 'jikan', 'external_id' => 1, 'name' => 'Safe Tag', 'is_adult' => false]);
        $adultTag = Tag::create(['source' => 'jikan', 'external_id' => 2, 'name' => 'Adult Tag', 'is_adult' => true]);
        Tag::create(['source' => 'jikan', 'external_id' => 3, 'name' => 'Unlinked Tag', 'is_adult' => false]);
        $hidden = Tag::create(['source' => 'jikan', 'external_id' => 4, 'name' => 'Only Adult Anime', 'is_adult' => false]);
        $anime->tags()->attach([$tag->id, $adultTag->id]);
        $adult->tags()->attach($hidden);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/anime/tags?q=tag')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $tag->id);
        $genre = Genre::create(['source' => 'jikan', 'external_id' => 1, 'name' => 'Action', 'slug' => 'action']);
        $studio = Studio::create(['source' => 'jikan', 'external_id' => 1, 'name' => 'Studio']);
        $anime->genres()->attach($genre);
        $anime->studios()->attach($studio);
        $this->getJson('/api/v1/anime/genres?q=ACTION')->assertOk()->assertJsonPath('data.0.slug', 'action');
        $this->getJson('/api/v1/anime/studios')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_pagination_filters_before_count_and_preserves_parameters_with_stable_ties(): void
    {
        $viewer = $this->viewer();
        $items = Anime::factory()->count(27)->create(['title' => 'Match', 'score' => 8]);
        Anime::factory()->create(['title' => 'Missing', 'score' => 10]);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/anime?q=Match&sort=score&order=desc')
            ->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 27)->assertJsonPath('data.0.id', $items->last()->id)
            ->assertJsonPath('links.next', fn ($url) => str_contains($url, 'q=Match') && str_contains($url, 'sort=score') && str_contains($url, 'page=2'));
        $this->getJson('/api/v1/anime?q=Match&sort=score&order=desc&page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.id', $items->first()->id);
    }

    public function test_title_sort_follows_the_displayed_title_ignoring_case_and_leading_quotes(): void
    {
        $viewer = $this->viewer();
        $expected = ['Chainsaw Man', 'death note', 'My Hero Academia', 'ROLL OVER AND DIE'];
        foreach ([['Boku no Hero Academia', 'My Hero Academia'], ['"Omae Gotoki ga Maou ni"', 'ROLL OVER AND DIE'], ['Chainsaw Man', null], ['death note', '  ']] as [$title, $english]) {
            $list = FranchiseList::factory()->create(['user_id' => $viewer->id]);
            $list->franchise->update(['title' => $title, 'title_english' => $english]);
            $anime = Anime::findOrFail($list->franchise->representative_anime_id);
            $anime->update(['title' => $title, 'title_english' => $english]);
            $list->seasons()->create(['anime_id' => $anime->id]);
        }
        $shown = fn (array $items, ?string $key = null) => collect($items)->map(fn ($item) => $key ? $item[$key] : $item)
            ->map(fn ($work) => trim((string) ($work['title_english'] ?? '')) ?: $work['title'])->all();

        $this->actingAs($viewer, 'sanctum');
        $this->assertSame($expected, $shown($this->getJson('/api/v1/anime/lists?sort=title&order=asc')->assertOk()->json('data'), 'franchise'));
        $this->assertSame($expected, $shown($this->getJson('/api/v1/anime/lists/seasons?sort=title&order=asc')->assertOk()->json('data'), 'anime'));
        $this->assertSame($expected, $shown($this->getJson('/api/v1/anime?sort=title&order=asc')->assertOk()->json('data')));
        $this->assertSame($expected, $shown($this->getJson('/api/v1/anime/franchises?sort=title&order=asc')->assertOk()->json('data')));
    }

    public function test_null_scores_sort_last_in_both_directions(): void
    {
        $viewer = $this->viewer();
        $missing = Anime::factory()->create(['score' => null]);
        Anime::factory()->create(['score' => 8]);
        $this->actingAs($viewer, 'sanctum');
        foreach (['asc', 'desc'] as $direction) {
            $this->getJson('/api/v1/anime?sort=score&order='.$direction)->assertOk()->assertJsonPath('data.1.id', $missing->id);
        }
    }

    #[TestWith(['anime', 'score_min=9&score_max=1', 'score_max'])]
    #[TestWith(['anime/franchises', 'seasons_min=3&seasons_max=1', 'seasons_max'])]
    #[TestWith(['anime/franchises', 'episodes_min=10&episodes_max=1', 'episodes_max'])]
    #[TestWith(['anime', 'year_from=2024&year_to=2020', 'year_to'])]
    #[TestWith(['character', 'favourites_min=10&favourites_max=1', 'favourites_max'])]
    #[TestWith(['anime/lists', 'score_min=9&score_max=1', 'score_max'])]
    #[TestWith(['anime/lists/seasons', 'status_id=0', 'status_id'])]
    #[TestWith(['anime', 'genre_ids[]=1&genre_ids[]=1', 'genre_ids.0'])]
    #[TestWith(['anime', 'sort=title;DROP TABLE animes', 'sort'])]
    #[TestWith(['character', 'q[]=bad', 'q'])]
    public function test_invalid_filters_return_422(string $path, string $query, string $field): void
    {
        $this->actingAs($this->viewer(), 'sanctum')->getJson('/api/v1/'.$path.'?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_text_filters_on_indexes_and_options_share_the_search_limit(): void
    {
        $viewer = $this->viewer();
        config(['api_limits.search' => 2]);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/anime?q=a')->assertOk();
        $this->getJson('/api/v1/anime/tags?q=a')->assertOk();
        $this->getJson('/api/v1/anime/lists?q=a')->assertTooManyRequests();
        $this->getJson('/api/v1/anime/lists')->assertOk();
    }

    public function test_new_endpoints_require_authentication_and_permissions(): void
    {
        $this->getJson('/api/v1/anime/filters')->assertUnauthorized();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['anime.import', 'character.import']);
        $this->actingAs($viewer, 'sanctum');
        foreach (['anime/filters', 'anime/franchises/filters', 'anime/lists/filters', 'anime/tags', 'character/filters', 'anime/lists/seasons'] as $path) {
            $this->getJson('/api/v1/'.$path)->assertForbidden();
        }
    }

    public function test_flat_library_query_count_does_not_grow_per_item(): void
    {
        $viewer = $this->viewer();
        $list = FranchiseList::factory()->create(['user_id' => $viewer->id]);
        $list->seasons()->create(['anime_id' => $list->franchise->representative_anime_id]);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/anime/lists/seasons')->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/anime/lists/seasons')->assertOk();
        $single = count(DB::getQueryLog());
        foreach (range(1, 4) as $number) {
            $anime = Anime::factory()->create(['franchise_id' => $list->franchise_id]);
            $list->seasons()->create(['anime_id' => $anime->id]);
        }
        DB::flushQueryLog();
        $this->getJson('/api/v1/anime/lists/seasons')->assertOk()->assertJsonCount(5, 'data');
        $this->assertLessThanOrEqual($single + 1, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_lista_de_personagens_filtra_por_personagem(): void
    {
        $viewer = $this->viewer();
        [$first, $second] = Character::factory()->count(2)->create();
        foreach ([$first, $second] as $character) {
            CharacterList::create(['user_id' => $viewer->id, 'character_id' => $character->id, 'visibility' => 'public']);
        }
        $this->actingAs($viewer, 'sanctum');
        foreach (['character/lists', "character/users/{$viewer->id}/lists"] as $path) {
            $this->getJson("/api/v1/{$path}?character_id={$first->id}")->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.character_id', $first->id);
        }
        $this->getJson('/api/v1/character/lists?character_id=0')->assertUnprocessable();
    }

    private function viewer(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }
}
