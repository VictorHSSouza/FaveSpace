<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Franchise;
use App\Models\User;
use App\Services\FranchiseService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class FranchiseRebuildFavoritesTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_uniao_transfere_favoritos_preservando_o_mais_antigo_e_idempotencia(): void
    {
        config(['services.anime.provider' => 'jikan']);
        $destination = Franchise::factory()->create();
        $source = Franchise::factory()->create();
        Anime::factory()->create(['franchise_id' => $destination->id]);
        $user = User::factory()->create();
        $older = $source->catalogFavorites()->create(['user_id' => $user->id]);
        $older->forceFill(['created_at' => '2026-01-01 10:00:00'])->save();
        $duplicate = $destination->catalogFavorites()->create(['user_id' => $user->id]);
        $other = $source->catalogFavorites()->create(['user_id' => User::factory()->create()->id]);
        $this->link($destination->representative_anime_id, $source->representative_anime_id);
        // Connect all destination members so they remain in the same component.
        foreach ($destination->animes as $anime) {
            if ($anime->id !== $destination->representative_anime_id) {
                $this->link($destination->representative_anime_id, $anime->id);
            }
        }
        Notification::fake();
        app(FranchiseService::class)->rebuild();
        $this->assertDatabaseHas('catalog_favorites', ['id' => $older->id, 'franchise_id' => $destination->id, 'created_at' => '2026-01-01 10:00:00']);
        $this->assertDatabaseMissing('catalog_favorites', ['id' => $duplicate->id]);
        $this->assertDatabaseHas('catalog_favorites', ['id' => $other->id, 'franchise_id' => $destination->id]);
        $this->assertDatabaseMissing('franchises', ['id' => $source->id]);
        app(FranchiseService::class)->rebuild();
        $this->assertDatabaseCount('catalog_favorites', 2);
        Notification::assertNothingSent();
    }

    public function test_uniao_mantem_as_resenhas_escondidas_sem_duplicar(): void
    {
        config(['services.anime.provider' => 'jikan']);
        $destination = Franchise::factory()->create();
        $source = Franchise::factory()->create();
        [$both, $one] = User::factory()->count(2)->create();
        DB::table('hidden_review_franchises')->insert([
            ['user_id' => $both->id, 'franchise_id' => $destination->id], ['user_id' => $both->id, 'franchise_id' => $source->id],
            ['user_id' => $one->id, 'franchise_id' => $source->id],
        ]);
        $this->link($destination->representative_anime_id, $source->representative_anime_id);
        app(FranchiseService::class)->rebuild();
        $this->assertDatabaseMissing('franchises', ['id' => $source->id]);
        $this->assertEqualsCanonicalizing([$both->id, $one->id], DB::table('hidden_review_franchises')->where('franchise_id', $destination->id)->pluck('user_id')->all());
    }

    public function test_divisao_preserva_id_e_favorito_no_componente_do_representante_historico(): void
    {
        $franchise = Franchise::factory()->create();
        $separate = Anime::factory()->create(['franchise_id' => $franchise->id]);
        $favorite = $franchise->catalogFavorites()->create(['user_id' => User::factory()->create()->id]);
        app(FranchiseService::class)->rebuild($franchise->source);
        $this->assertSame($franchise->id, $franchise->representative->fresh()->franchise_id);
        $this->assertNotSame($franchise->id, $separate->fresh()->franchise_id);
        $this->assertDatabaseHas('catalog_favorites', ['id' => $favorite->id, 'franchise_id' => $franchise->id]);
        $this->assertDatabaseCount('catalog_favorites', 1);
    }

    public function test_falha_reverte_uniao_transferencia_e_limpeza(): void
    {
        $first = Franchise::factory()->create();
        $second = Franchise::factory()->create();
        $favorite = $second->catalogFavorites()->create(['user_id' => User::factory()->create()->id]);
        $this->link($first->representative_anime_id, $second->representative_anime_id);
        try {
            app(FranchiseService::class)->rebuild($first->source, function (string $stage): void {
                if (str_contains($stage, 'Cleaning orphan')) {
                    throw new RuntimeException('Simulated failure');
                }
            });
            $this->fail('Rebuild must fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated failure', $exception->getMessage());
        }
        $this->assertDatabaseHas('catalog_favorites', ['id' => $favorite->id, 'franchise_id' => $second->id]);
        $this->assertSame($second->id, $second->representative->fresh()->franchise_id);
    }

    public function test_limpeza_preserva_franquia_vazia_referenciada_por_favorito(): void
    {
        $empty = DB::table('franchises')->insertGetId(['source' => 'jikan', 'title' => 'Historical']);
        Franchise::factory()->create(['source' => 'jikan']);
        DB::table('catalog_favorites')->insert(['user_id' => User::factory()->create()->id, 'franchise_id' => $empty]);
        app(FranchiseService::class)->rebuild('jikan');
        $this->assertDatabaseHas('franchises', ['id' => $empty]);
    }

    private function link(int $first, int $second): void
    {
        DB::table('anime_relations')->insert(['anime_id' => $first, 'related_anime_id' => $second, 'relation_type' => 'SEQUEL']);
    }
}
