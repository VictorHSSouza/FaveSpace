<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Services\FranchiseService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class FranchiseSplitsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Franchise $franchise;

    private Anime $first;

    private Anime $second;

    private Anime $third;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anime.provider' => 'jikan']);
        $this->franchise = Franchise::factory()->create(['source' => 'jikan']);
        $this->first = $this->franchise->representative;
        $this->first->update(['external_id' => 900001, 'type' => 'TV', 'start_date' => '2002-01-01']);
        $this->second = Anime::factory()->create(['source' => 'jikan', 'franchise_id' => $this->franchise->id, 'external_id' => 900002, 'type' => 'TV', 'start_date' => '2017-01-01']);
        $this->third = Anime::factory()->create(['source' => 'jikan', 'franchise_id' => $this->franchise->id, 'external_id' => 900003, 'type' => 'TV', 'start_date' => '2023-01-01']);
        $this->link($this->first->id, $this->second->id);
        $this->link($this->second->id, $this->third->id);
    }

    public function test_corte_separa_a_franquia_mantendo_o_id_e_avisa_corte_sem_relacao(): void
    {
        $this->splits(cuts: [
            [900001, 900002, 'Primeira ↔ segunda'],
            [900001, 900003, 'Corte sem ligação'],
            [900001, 999999, 'Anime ausente'],
        ], separate: [[900001, 900002, 'Primeira × segunda']]);

        $messages = [];
        app(FranchiseService::class)->rebuild('jikan', function (string $message) use (&$messages): void {
            $messages[] = $message;
        });

        $this->assertSame($this->franchise->id, $this->first->fresh()->franchise_id);
        $split = $this->second->fresh()->franchise_id;
        $this->assertNotSame($this->franchise->id, $split);
        $this->assertSame($split, $this->third->fresh()->franchise_id);
        $this->assertContains('Corte sem relação no catálogo: Corte sem ligação', $messages);
        $this->assertContains('Anime fora do catálogo em franchise_splits (cuts): Anime ausente', $messages);

        $this->assertSame(0, app(FranchiseService::class)->rebuild('jikan'));
        $this->assertSame($split, $this->second->fresh()->franchise_id);
    }

    public function test_par_separado_que_continua_junto_falha_sem_gravar(): void
    {
        $other = Franchise::factory()->create(['source' => 'jikan']);
        $other->representative->update(['external_id' => 900004]);
        $this->link($this->third->id, $other->representative_anime_id);
        $this->splits(separate: [[900001, 900004, 'Primeira × outra']]);

        try {
            app(FranchiseService::class)->rebuild('jikan');
            $this->fail('O recálculo deveria falhar.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Primeira × outra', $exception->getMessage());
        }

        $this->assertSame($other->id, $other->representative->fresh()->franchise_id);
        $this->assertDatabaseHas('franchises', ['id' => $other->id]);
    }

    public function test_simulacao_relata_sem_gravar(): void
    {
        $this->splits(cuts: [[900001, 900002, 'Primeira ↔ segunda']]);
        $franchises = Franchise::count();

        $this->artisan('anime:rebuild-franchises', ['--source' => 'jikan', '--dry-run' => true])
            ->expectsOutputToContain('2 anime(s) mudariam de franquia')
            ->expectsOutputToContain('nada foi gravado')
            ->assertSuccessful();

        $this->assertSame($this->franchise->id, $this->second->fresh()->franchise_id);
        $this->assertSame($franchises, Franchise::count());
    }

    public function test_divisao_apaga_stubs_e_leva_temporada_com_registro_para_a_entrada_nova(): void
    {
        $list = FranchiseList::factory()->create(['franchise_id' => $this->franchise->id]);
        $firstSeason = $this->season($list->id, $this->first->id, score: 7);
        $stub = $this->season($list->id, $this->second->id);
        $rated = $this->season($list->id, $this->third->id, score: 8);
        // Toda temporada tem uma publicação, mesmo sem resenha: isso não é registro próprio.
        DB::table('review_publications')->insert(['anime_list_id' => $stub, 'history_visibility' => 'private']);
        $this->splits(cuts: [[900001, 900002, 'Primeira ↔ segunda']]);

        app(FranchiseService::class)->rebuild('jikan');

        $this->assertSame([$firstSeason], DB::table('anime_lists')->where('franchise_list_id', $list->id)->pluck('id')->all());
        $this->assertDatabaseMissing('anime_lists', ['id' => $stub]);
        $newList = FranchiseList::query()->where('user_id', $list->user_id)
            ->where('franchise_id', $this->second->fresh()->franchise_id)->firstOrFail();
        $this->assertDatabaseHas('anime_lists', ['id' => $rated, 'franchise_list_id' => $newList->id, 'score' => 8]);
        $this->assertDatabaseHas('anime_lists', ['franchise_list_id' => $newList->id, 'anime_id' => $this->second->id]);
        $this->assertSame(2, DB::table('anime_lists')->where('franchise_list_id', $newList->id)->count());
    }

    public function test_entrada_com_todo_o_registro_na_parte_separada_muda_de_franquia_inteira(): void
    {
        $list = FranchiseList::factory()->create(['franchise_id' => $this->franchise->id, 'score' => 6]);
        $list->reviews()->create(['review' => 'Sobre a segunda obra', 'visibility' => 'public']);
        $this->season($list->id, $this->first->id);
        $watched = $this->season($list->id, $this->second->id, progress: 31);
        $this->splits(cuts: [[900001, 900002, 'Primeira ↔ segunda']]);

        app(FranchiseService::class)->rebuild('jikan');

        $split = $this->second->fresh()->franchise_id;
        $this->assertDatabaseHas('franchise_lists', ['id' => $list->id, 'franchise_id' => $split, 'score' => 6]);
        $this->assertSame(1, FranchiseList::query()->where('user_id', $list->user_id)->count());
        $this->assertDatabaseHas('anime_lists', ['id' => $watched, 'franchise_list_id' => $list->id, 'progress' => 31]);
        $this->assertDatabaseMissing('anime_lists', ['franchise_list_id' => $list->id, 'anime_id' => $this->first->id]);
        $this->assertDatabaseHas('anime_lists', ['franchise_list_id' => $list->id, 'anime_id' => $this->third->id]);
        $this->assertSame(1, $list->reviews()->count());
    }

    public function test_divisao_sem_temporada_com_registro_nao_cria_entrada(): void
    {
        $this->popularity(first: 5000, second: 100, third: 200);
        $list = FranchiseList::factory()->create(['franchise_id' => $this->franchise->id]);
        foreach ([$this->first, $this->second, $this->third] as $anime) {
            $season = $this->season($list->id, $anime->id);
            DB::table('review_publications')->insert(['anime_list_id' => $season, 'history_visibility' => 'private']);
        }
        $this->splits(cuts: [[900001, 900002, 'Primeira ↔ segunda']]);

        app(FranchiseService::class)->rebuild('jikan');

        $this->assertSame(1, FranchiseList::query()->where('user_id', $list->user_id)->count());
        $this->assertSame(1, DB::table('anime_lists')->where('franchise_list_id', $list->id)->count());
    }

    public function test_entrada_sem_registro_por_temporada_segue_a_parte_mais_popular(): void
    {
        $this->popularity(first: 100, second: 640000, third: 300000);
        $list = FranchiseList::factory()->create(['franchise_id' => $this->franchise->id, 'score' => 7.5]);
        $list->reviews()->create(['review' => 'Sobre a obra popular', 'visibility' => 'public']);
        foreach ([$this->first, $this->second, $this->third] as $anime) {
            $this->season($list->id, $anime->id);
        }
        $this->splits(cuts: [[900001, 900002, 'Primeira ↔ segunda']]);

        app(FranchiseService::class)->rebuild('jikan');

        $split = $this->second->fresh()->franchise_id;
        $this->assertNotSame($this->franchise->id, $split);
        $this->assertDatabaseHas('franchise_lists', ['id' => $list->id, 'franchise_id' => $split, 'score' => 7.5]);
        $this->assertSame(1, FranchiseList::query()->where('user_id', $list->user_id)->count());
        $this->assertEqualsCanonicalizing(
            [$this->second->id, $this->third->id],
            DB::table('anime_lists')->where('franchise_list_id', $list->id)->pluck('anime_id')->all()
        );
        $this->assertSame(1, $list->reviews()->count());

        $this->assertSame(0, app(FranchiseService::class)->rebuild('jikan'));
        $this->assertDatabaseHas('franchise_lists', ['id' => $list->id, 'franchise_id' => $split]);
    }

    /**
     * Configuração real: as duas adaptações de Fruits Basket, ligadas só por ALTERNATIVE, viram
     * franquias diferentes e relacionadas. A de 2001 mantém o id; quem só registrou a de 2019, ou não
     * registrou temporada nenhuma (vai para a mais popular), leva a entrada inteira.
     */
    public function test_fruits_basket_de_2001_e_de_2019_viram_franquias_relacionadas(): void
    {
        config(['services.anime.provider' => 'anilist']);
        $franchise = Franchise::factory()->create(['source' => 'anilist']);
        $old = $franchise->representative;
        $old->update(['source' => 'anilist', 'external_id' => 120, 'type' => 'TV', 'start_date' => '2001-07-05', 'popularity' => 100531]);
        $seasons = [];
        foreach ([[105334, '2019-04-06', 315235], [111762, '2020-04-07', 188346], [124194, '2021-04-06', 179018], [136192, '2022-02-18', 50031]] as [$externalId, $start, $popularity]) {
            $seasons[] = Anime::factory()->create(['source' => 'anilist', 'franchise_id' => $franchise->id, 'external_id' => $externalId, 'type' => 'TV', 'start_date' => $start, 'popularity' => $popularity]);
        }
        DB::table('anime_relations')->insert([
            ['anime_id' => $old->id, 'related_anime_id' => $seasons[0]->id, 'relation_type' => 'ALTERNATIVE'],
            ['anime_id' => $seasons[0]->id, 'related_anime_id' => $old->id, 'relation_type' => 'ALTERNATIVE'],
        ]);
        foreach ([[0, 1], [1, 2], [2, 3]] as [$from, $to]) {
            $this->link($seasons[$from]->id, $seasons[$to]->id);
        }
        $watched2019 = FranchiseList::factory()->create(['franchise_id' => $franchise->id, 'score' => 9]);
        $this->season($watched2019->id, $seasons[1]->id, progress: 25);
        // Toda entrada tem uma temporada, vazia, para cada anime da franquia.
        $scoreOnly = FranchiseList::factory()->create(['franchise_id' => $franchise->id, 'score' => 8]);
        foreach ([$old, ...$seasons] as $anime) {
            $this->season($scoreOnly->id, $anime->id);
        }
        $watched2001 = FranchiseList::factory()->create(['franchise_id' => $franchise->id, 'score' => 6]);
        $this->season($watched2001->id, $old->id, progress: 26);

        app(FranchiseService::class)->rebuild('anilist');

        $this->assertSame($franchise->id, $old->fresh()->franchise_id);
        $new = $seasons[0]->fresh()->franchise_id;
        $this->assertNotSame($franchise->id, $new);
        foreach ($seasons as $season) {
            $this->assertSame($new, $season->fresh()->franchise_id);
        }
        $this->assertDatabaseHas('franchise_lists', ['id' => $watched2019->id, 'franchise_id' => $new, 'score' => 9]);
        $this->assertDatabaseHas('franchise_lists', ['id' => $scoreOnly->id, 'franchise_id' => $new, 'score' => 8]);
        $this->assertDatabaseHas('franchise_lists', ['id' => $watched2001->id, 'franchise_id' => $franchise->id, 'score' => 6]);
        $related = app(FranchiseService::class)->relatedFranchises($franchise->fresh());
        $this->assertSame([[$new, 'related']], array_map(fn (array $item) => [$item['id'], $item['relation']], $related));

        $this->assertSame(0, app(FranchiseService::class)->rebuild('anilist'));
    }

    private function popularity(int $first, int $second, int $third): void
    {
        $this->first->update(['popularity' => $first]);
        $this->second->update(['popularity' => $second]);
        $this->third->update(['popularity' => $third]);
    }

    /**
     * @param  list<array{int, int, string}>  $cuts
     * @param  list<array{int, int, string}>  $separate
     */
    private function splits(array $cuts = [], array $separate = []): void
    {
        config(['franchise_splits.jikan' => ['cuts' => $cuts, 'separate' => $separate]]);
    }

    private function season(int $listId, int $animeId, ?int $score = null, ?int $progress = null): int
    {
        return DB::table('anime_lists')->insertGetId([
            'franchise_list_id' => $listId,
            'anime_id' => $animeId,
            'score' => $score,
            'progress' => $progress,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function link(int $first, int $second): void
    {
        DB::table('anime_relations')->insert(['anime_id' => $first, 'related_anime_id' => $second, 'relation_type' => 'SEQUEL']);
    }
}
