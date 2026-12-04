<?php

namespace Tests\Feature;

use App\DTOs\AnimeData;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Description;
use App\Models\User;
use App\Services\AnimeService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class DescriptionTest extends TestCase
{
    use RefreshDatabase;

    private const MOVE_MIGRATION = 'migrations/2026_12_04_120100_move_catalog_texts_to_descriptions.php';

    private function animeData(?string $synopsis): AnimeData
    {
        return new AnimeData(
            externalId: 501, malId: null, title: 'Described', titleEnglish: null, titleJapanese: null,
            type: 'TV', episodes: 12, status: null, score: null, synopsis: $synopsis, source: 'anilist',
        );
    }

    public function test_import_keeps_one_clean_provider_text_and_never_touches_other_origins(): void
    {
        $service = app(AnimeService::class);
        $anime = $service->upsertAnime($this->animeData("First text.\n(Source: AniDB)"));

        $this->assertSame('First text.', $anime->synopsis);
        $this->assertDatabaseHas('descriptions', [
            'describable_type' => 'anime', 'describable_id' => $anime->id, 'language' => 'en',
            'origin' => 'provider', 'provider' => 'anilist', 'source_credit' => 'AniDB', 'status' => 'approved',
        ]);

        $written = Description::factory()->for($anime, 'describable')->create([
            'language' => 'pt-BR', 'origin' => 'favespace', 'provider' => null, 'text' => 'Texto do FaveSpace.',
        ]);
        $anime = $service->upsertAnime($this->animeData('Second text.'));

        $this->assertSame('Second text.', $anime->synopsis);
        $this->assertSame(1, Description::where('origin', 'provider')->count());
        $this->assertNull(Description::where('origin', 'provider')->value('source_credit'));
        $this->assertSame('Texto do FaveSpace.', $written->fresh()->text);

        $anime = $service->upsertAnime($this->animeData(null));

        $this->assertNull($anime->synopsis);
        $this->assertDatabaseMissing('descriptions', ['origin' => 'provider']);
        $this->assertDatabaseHas('descriptions', ['id' => $written->id]);
    }

    public function test_catalog_endpoints_keep_serving_the_provider_text(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('user');
        $character = Character::factory()->create();
        Description::factory()->for($character, 'describable')->create(['text' => 'Pirate captain.']);
        Description::factory()->for($character, 'describable')->community()->create(['text' => 'Capitão pirata.']);

        $this->actingAs($user, 'sanctum')->getJson("/api/v1/character/{$character->id}")
            ->assertOk()
            ->assertJsonPath('data.about', 'Pirate captain.');
    }

    public function test_only_one_approved_description_per_item_and_language(): void
    {
        $anime = Anime::factory()->create();
        Description::factory()->for($anime, 'describable')->create();
        Description::factory()->for($anime, 'describable')->community('en')->create();

        $this->expectException(QueryException::class);
        Description::factory()->for($anime, 'describable')->create(['origin' => 'favespace', 'provider' => null]);
    }

    public function test_moving_texts_copies_them_clean_and_rollback_restores_the_columns(): void
    {
        $migration = require database_path(self::MOVE_MIGRATION);
        $kept = Anime::factory()->create();
        Description::factory()->for($kept, 'describable')->create(['text' => 'Already moved.']);

        $migration->down();
        $this->assertSame('Already moved.', DB::table('animes')->where('id', $kept->id)->value('synopsis'));

        $raw = Anime::factory()->create();
        DB::table('animes')->where('id', $raw->id)->update(['synopsis' => "**Raw** text.\n(Source: IMDB)"]);
        $character = Character::factory()->create();
        DB::table('characters')->where('id', $character->id)->update(['about' => '~!Spoiler only.!~']);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('animes', 'synopsis'));
        $this->assertFalse(Schema::hasColumn('characters', 'about'));
        $this->assertSame(1, Description::where('describable_id', $kept->id)->where('describable_type', 'anime')->count());
        $this->assertDatabaseHas('descriptions', [
            'describable_type' => 'anime', 'describable_id' => $raw->id, 'text' => 'Raw text.', 'source_credit' => 'IMDB',
        ]);
        $this->assertDatabaseMissing('descriptions', ['describable_type' => 'character', 'describable_id' => $character->id]);
    }

    public function test_dropping_the_table_is_refused_when_texts_beyond_the_provider_exist(): void
    {
        $migration = require database_path('migrations/2026_12_04_120000_create_descriptions_table.php');
        Description::factory()->community()->create();

        $this->expectException(RuntimeException::class);
        $migration->down();
    }
}
