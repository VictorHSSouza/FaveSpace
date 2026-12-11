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

    public function test_character_shows_the_provider_text_until_a_pt_br_is_approved(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('user');
        $author = User::factory()->create(['name' => 'Autora']);
        $character = Character::factory()->create();
        Description::factory()->for($character, 'describable')->create(['text' => 'Pirate captain.', 'source_credit' => 'AniDB']);
        $pending = Description::factory()->for($character, 'describable')->community()->create([
            'text' => 'Capitão pirata.', 'submitted_by' => $author->id,
        ]);

        // A sugestão pendente não aparece: cai no inglês do provedor, com a origem.
        $this->actingAs($user, 'sanctum')->getJson("/api/v1/character/{$character->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.about')
            ->assertJsonPath('data.description.text', 'Pirate captain.')
            ->assertJsonPath('data.description.language', 'en')
            ->assertJsonPath('data.description.origin', 'provider')
            ->assertJsonPath('data.description.source_credit', 'AniDB')
            ->assertJsonPath('data.description.author', null)
            ->assertJsonPath('data.description_languages', ['en']);

        $pending->update(['status' => 'approved']);

        $this->actingAs($user, 'sanctum')->getJson("/api/v1/character/{$character->id}", ['Accept-Language' => 'pt-BR'])
            ->assertJsonPath('data.description.text', 'Capitão pirata.')
            ->assertJsonPath('data.description.origin', 'community')
            ->assertJsonPath('data.description.author.name', 'Autora')
            ->assertJsonPath('data.description_languages', ['en', 'pt-BR']);
    }

    public function test_language_chain_follows_lang_then_accept_language_then_pt_br(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('user');
        $anime = Anime::factory()->create();
        Description::factory()->for($anime, 'describable')->create(['text' => 'English text.']);
        Description::factory()->for($anime, 'describable')->create([
            'language' => 'pt-BR', 'origin' => 'favespace', 'provider' => null, 'text' => 'Texto em português.',
        ]);
        $show = fn (string $query = '', array $headers = []) => $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/anime/{$anime->id}{$query}", $headers)->assertOk();

        // Sem pedido, o pt-BR vem primeiro; idioma desconhecido cai na cadeia.
        $show('', ['Accept-Language' => ''])->assertJsonPath('data.description.text', 'Texto em português.');
        $show('?lang=fr', ['Accept-Language' => 'fr-FR'])->assertJsonPath('data.description.language', 'pt-BR');
        $show('?lang=en')->assertJsonPath('data.description.text', 'English text.');
        $show('', ['Accept-Language' => 'en-US,en;q=0.9'])->assertJsonPath('data.description.language', 'en');
        $show('?lang=pt-BR', ['Accept-Language' => 'en-US'])->assertJsonPath('data.description.language', 'pt-BR');
        $show('', ['Accept-Language' => 'pt'])->assertJsonPath('data.description.language', 'pt-BR');
    }

    public function test_lists_resolve_the_language_with_one_query_for_all_descriptions(): void
    {
        $animes = Anime::factory()->count(3)->create();
        $animes->each(fn (Anime $anime) => Description::factory()->for($anime, 'describable')->create());

        DB::enableQueryLog();
        $loaded = Anime::query()->whereIn('id', $animes->pluck('id'))->get();
        $texts = $loaded->map(fn (Anime $anime) => $anime->describeIn(['pt-BR', 'en'])?->text);

        $this->assertCount(3, $texts->filter());
        // Uma consulta para os animes e uma para as descrições de todos eles.
        $this->assertCount(2, DB::getQueryLog());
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
