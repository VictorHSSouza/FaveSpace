<?php

namespace Tests\Feature;

use App\DTOs\AnimeData;
use App\Jobs\ImportCatalogPage;
use App\Models\Anime;
use App\Models\AnimeImage;
use App\Models\CharacterImage;
use App\Models\User;
use App\Services\AnimeService;
use App\Services\CharacterService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class ImportValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'anilist']);
    }

    #[TestWith(['anime', ['page' => 0], 'page'])]
    #[TestWith(['anime', ['limit' => 26], 'limit'])]
    #[TestWith(['anime', ['limit' => 'abc'], 'limit'])]
    #[TestWith(['character', [], 'external_id'])]
    #[TestWith(['character', ['external_id' => -1], 'external_id'])]
    #[TestWith(['character', ['external_id' => 1, 'mal_id' => 2], 'mal_id'])]
    public function test_importacao_invalida_retorna_422_sem_consultar_provider(string $endpoint, array $payload, string $field): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response([])]);
        $user = User::factory()->create();
        $user->assignRole('editor');

        $this->actingAs($user, 'sanctum')->postJson("/api/v1/{$endpoint}/import", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        Http::assertNothingSent();
    }

    public function test_importacao_honra_limite_enviado_e_distingue_catalogo_vazio(): void
    {
        Queue::fake([ImportCatalogPage::class]);
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response(['data' => ['Page' => ['media' => []]]])]);
        $user = User::factory()->create();
        $user->assignRole('editor');

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/import', ['page' => 2, 'limit' => 3])
            ->assertStatus(202)->assertJsonPath('data.status', 'queued');
        Queue::assertPushed(ImportCatalogPage::class);
        (new ImportCatalogPage($response->json('data.id')))->handle();
        $this->getJson('/api/v1/imports/'.$response->json('data.id'))->assertOk()->assertJsonPath('data.status', 'completed');

        Http::assertSent(fn ($request) => $request['variables']['page'] === 2 && $request['variables']['perPage'] === 3);
    }

    #[TestWith([200, ['errors' => [['message' => 'Provider failure']]]])]
    #[TestWith([503, []])]
    #[TestWith([200, ['unexpected' => true]])]
    public function test_falha_do_provider_mantem_importacao_para_retry_sem_expor_resposta(int $status, array $body): void
    {
        Sleep::fake();
        Queue::fake([ImportCatalogPage::class]);
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response($body, $status)]);
        $user = User::factory()->create();
        $user->assignRole('editor');

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/import')->assertStatus(202);
        Queue::assertPushed(ImportCatalogPage::class);
        (new ImportCatalogPage($response->json('data.id')))->handle();
        $this->getJson('/api/v1/imports/'.$response->json('data.id'))
            ->assertOk()->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.error', 'Provider temporarily unavailable.');
        Http::assertSentCount($status === 503 ? 2 : 1);
    }

    public function test_usuario_comum_nao_importa(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response([])]);
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/import')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_falha_em_relacao_desfaz_gravacao_do_anime(): void
    {
        $data = new AnimeData(
            externalId: 123, malId: null, title: 'Atomic import', titleEnglish: null,
            titleJapanese: null, type: 'TV', episodes: 12, status: null, score: null,
            synopsis: null, source: 'anilist', images: [['type' => 'cover', 'url' => 'https://example.com/image.jpg']],
        );
        AnimeImage::creating(function (): void {
            throw new RuntimeException('Relation could not be saved');
        });

        try {
            app(AnimeService::class)->upsertAnime($data);
            $this->fail('Import should fail when a relation cannot be saved.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Relation could not be saved', $exception->getMessage());
        } finally {
            AnimeImage::flushEventListeners();
        }

        $this->assertDatabaseMissing('animes', ['external_id' => 123, 'source' => 'anilist']);
        $this->assertDatabaseCount('anime_images', 0);
    }

    public function test_falha_em_imagem_desfaz_personagem_e_preserva_anime(): void
    {
        $anime = Anime::factory()->create(['source' => 'anilist', 'external_id' => 500]);
        Http::fake(['https://graphql.anilist.co' => Http::response(['data' => ['Media' => ['characters' => [
            'edges' => [['role' => 'MAIN', 'node' => ['id' => 900, 'name' => ['full' => 'Atomic character'], 'image' => ['large' => 'https://example.com/character.jpg']]]],
            'pageInfo' => ['hasNextPage' => false],
        ]]]])]);
        CharacterImage::creating(function (): void {
            throw new RuntimeException('Character image could not be saved');
        });
        try {
            app(CharacterService::class)->importCharactersPage(500);
            $this->fail('Character import should be atomic.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Character image could not be saved', $exception->getMessage());
        } finally {
            CharacterImage::flushEventListeners();
        }
        $this->assertDatabaseMissing('characters', ['external_id' => 900, 'source' => 'anilist']);
        $this->assertDatabaseHas('animes', ['id' => $anime->id]);
        Http::assertSentCount(1);
    }
}
