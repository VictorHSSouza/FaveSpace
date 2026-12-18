<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Collection;
use App\Models\Franchise;
use App\Models\User;
use App\Services\FranchiseService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_uniao_mantem_o_sem_interesse_do_explorar_sem_duplicar(): void
    {
        [$destination, $source] = Franchise::factory()->count(2)->create();
        [$both, $one] = User::factory()->count(2)->create();
        DB::table('discover_dismissals')->insert([
            ['user_id' => $both->id, 'franchise_id' => $destination->id], ['user_id' => $both->id, 'franchise_id' => $source->id],
            ['user_id' => $one->id, 'franchise_id' => $source->id],
        ]);
        $this->link($destination->representative_anime_id, $source->representative_anime_id);
        app(FranchiseService::class)->rebuild();
        $this->assertDatabaseMissing('franchises', ['id' => $source->id]);
        $this->assertEqualsCanonicalizing([$both->id, $one->id], DB::table('discover_dismissals')->where('franchise_id', $destination->id)->pluck('user_id')->all());
    }

    public function test_uniao_mantem_o_feed_e_os_animes_enviados_em_mensagens(): void
    {
        [$destination, $source] = Franchise::factory()->count(2)->create();
        [$ana, $bia] = User::factory()->count(2)->create();
        $event = DB::table('feed_events')->insertGetId([
            'user_id' => $ana->id, 'kind' => 'completed', 'subject_type' => 'franchise', 'subject_id' => 1,
            'franchise_id' => $source->id, 'occurred_at' => now(), 'created_at' => now(),
        ]);
        $conversation = DB::table('conversations')->insertGetId(['user_low_id' => $ana->id, 'user_high_id' => $bia->id]);
        $message = DB::table('messages')->insertGetId([
            'conversation_id' => $conversation, 'sender_id' => $ana->id, 'attachment_type' => 'franchise', 'attachment_id' => $source->id,
        ]);
        $this->link($destination->representative_anime_id, $source->representative_anime_id);

        app(FranchiseService::class)->rebuild();

        $this->assertDatabaseMissing('franchises', ['id' => $source->id]);
        $this->assertSame($destination->id, (int) DB::table('feed_events')->where('id', $event)->value('franchise_id'));
        $this->assertSame($destination->id, (int) DB::table('messages')->where('id', $message)->value('attachment_id'));
    }

    public function test_uniao_transfere_os_itens_de_colecao_e_repetir_nao_muda_nada(): void
    {
        [$destination, $source, $other] = Franchise::factory()->count(3)->create();
        $collection = $this->collection([[$other, null], [$source, 'Chorei muito']]);
        $item = $collection->items()->where('franchise_id', $source->id)->sole();
        $this->link($destination->representative_anime_id, $source->representative_anime_id);
        $expected = [[$other->id, 1, null], [$destination->id, 2, 'Chorei muito']];

        app(FranchiseService::class)->rebuild();
        $this->assertDatabaseMissing('franchises', ['id' => $source->id]);
        $this->assertSame($expected, $this->itemsOf($collection));
        $this->assertSame($destination->id, $item->fresh()->franchise_id);

        app(FranchiseService::class)->rebuild();
        $this->assertSame($expected, $this->itemsOf($collection));
    }

    #[DataProvider('duplicateNotes')]
    public function test_uniao_junta_itens_repetidos_da_colecao_sem_perder_a_nota(bool $sourceFirst, ?string $firstNote, ?string $secondNote, ?string $expected): void
    {
        [$destination, $source, $before, $between, $after] = Franchise::factory()->count(5)->create();
        [$first, $second] = $sourceFirst ? [$source, $destination] : [$destination, $source];
        $collection = $this->collection([[$before, null], [$first, $firstNote], [$between, 'Meio'], [$second, $secondNote], [$after, 'Fim']]);
        $this->link($destination->representative_anime_id, $source->representative_anime_id);

        foreach (['união', 'repetição'] as $run) {
            app(FranchiseService::class)->rebuild();
            $this->assertSame(
                [[$before->id, 1, null], [$destination->id, 2, $expected], [$between->id, 3, 'Meio'], [$after->id, 4, 'Fim']],
                $this->itemsOf($collection),
                $run,
            );
        }
        $this->assertDatabaseMissing('franchises', ['id' => $source->id]);
    }

    /** @return array<string, array{bool, ?string, ?string, ?string}> */
    public static function duplicateNotes(): array
    {
        $long = str_repeat('ã', 280);

        return [
            'só a origem tem nota' => [false, null, 'Da origem', 'Da origem'],
            'só o destino tem nota' => [true, null, 'Do destino', 'Do destino'],
            'sem notas' => [true, null, null, null],
            'notas iguais' => [false, 'Igual', 'Igual', 'Igual'],
            'duas notas' => [true, 'Da origem', 'Do destino', 'Da origem / Do destino'],
            'duas notas que não cabem' => [false, $long, 'Da origem', $long],
        ];
    }

    public function test_limpeza_preserva_franquia_vazia_que_esta_numa_colecao(): void
    {
        $empty = DB::table('franchises')->insertGetId(['source' => 'jikan', 'title' => 'Historical']);
        $unused = DB::table('franchises')->insertGetId(['source' => 'jikan', 'title' => 'Unused']);
        Franchise::factory()->create(['source' => 'jikan']);
        $collection = $this->collection([[Franchise::findOrFail($empty), 'Guardado']]);
        app(FranchiseService::class)->rebuild('jikan');
        $this->assertSame([[$empty, 1, 'Guardado']], $this->itemsOf($collection));
        $this->assertDatabaseMissing('franchises', ['id' => $unused]);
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

    /** @param list<array{Franchise, ?string}> $items franquia e nota, na ordem da coleção */
    private function collection(array $items): Collection
    {
        $collection = Collection::create(['user_id' => User::factory()->create()->id, 'title' => 'Para chorar', 'kind' => 'anime']);
        foreach ($items as $index => [$franchise, $note]) {
            $collection->items()->create(['franchise_id' => $franchise->id, 'position' => $index + 1, 'note' => $note]);
        }

        return $collection;
    }

    /** @return list<array{int, int, ?string}> franquia, posição e nota */
    private function itemsOf(Collection $collection): array
    {
        return $collection->items()->get()->map(fn ($item) => [$item->franchise_id, (int) $item->position, $item->note])->all();
    }

    private function link(int $first, int $second): void
    {
        DB::table('anime_relations')->insert(['anime_id' => $first, 'related_anime_id' => $second, 'relation_type' => 'SEQUEL']);
    }
}
