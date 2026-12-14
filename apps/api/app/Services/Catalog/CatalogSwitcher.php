<?php

namespace App\Services\Catalog;

use App\DTOs\AnimeData;
use App\Models\Anime;
use App\Models\CatalogStaging;
use App\Services\AnimeService;
use App\Services\FranchiseService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Troca a fonte do catálogo mantendo os IDs internos: cada anime pareado e já baixado recebe os
 * dados da fonte nova; as relações passam a ser as da fonte nova; as franquias são refeitas (os
 * IDs delas se mantêm quando possível) e os personagens ligados continuam, sem foto nem o texto da
 * fonte antiga. Animes sem par ficam como estão. Simula por padrão: tudo numa transação desfeita.
 */
class CatalogSwitcher
{
    /** Registros cujo total não pode cair com a troca. */
    private const COUNTED = ['franchise_lists', 'franchise_list_scores', 'franchise_list_reviews', 'anime_list_reviews', 'anime_list_scores', 'catalog_favorites', 'collection_items'];

    public function __construct(private AnimeService $animes, private FranchiseService $franchises) {}

    /**
     * @param  callable(string): void  $progress
     * @return array{switched: int, skipped: list<string>, counts: array<string, array{0: int, 1: int}>, missing: int}
     */
    public function switch(string $target, string $from, bool $apply, callable $progress): array
    {
        $rollback = new RuntimeException('dry run');
        $result = ['switched' => 0, 'skipped' => [], 'counts' => [], 'missing' => 0, 'new_entries' => []];
        try {
            DB::transaction(function () use ($target, $from, $apply, $progress, $rollback, &$result): void {
                $before = $this->counts();
                $lastEntry = (int) DB::table('franchise_lists')->max('id');
                $pairs = DB::table('catalog_matches as m')->join('animes as a', 'a.id', '=', 'm.anime_id')
                    ->leftJoin('catalog_staging as s', fn ($join) => $join->on('s.external_id', '=', 'm.external_id')->where('s.target', '=', $target))
                    ->where('m.target', $target)->whereNotNull('m.external_id')->where('a.source', $from)
                    ->get(['m.anime_id', 'm.external_id', 's.id as staging_id']);
                $result['missing'] = $pairs->whereNull('staging_id')->count();
                $pairs = $pairs->whereNotNull('staging_id');
                $progress("Pares prontos: {$pairs->count()}; sem dados baixados: {$result['missing']}.");

                $switched = [];
                foreach ($pairs->chunk(200) as $chunk) {
                    $staging = CatalogStaging::whereIn('id', $chunk->pluck('staging_id'))->get()->keyBy('id');
                    $models = Anime::whereIn('id', $chunk->pluck('anime_id'))->get()->keyBy('id');
                    foreach ($chunk as $pair) {
                        $existing = Anime::where('source', $target)->where('external_id', $pair->external_id)->first();
                        if ($existing !== null && ! $this->removeUnreferenced($existing)) {
                            $result['skipped'][] = "Anime #{$pair->anime_id}: o item {$pair->external_id} já existe na fonte nova e está em uso.";

                            continue;
                        }
                        $this->animes->rewriteAnime($models[$pair->anime_id], AnimeData::fromArray($staging[$pair->staging_id]->anime));
                        $switched[(int) $pair->anime_id] = (int) $pair->staging_id;
                    }
                    $progress('Reescritos: '.count($switched).'...');
                }
                $result['switched'] = count($switched);
                if ($switched !== []) {
                    $this->replaceRelations($target, $switched);
                    $this->moveFranchisesAndCharacters($target, $from, array_keys($switched));
                    $progress('Refazendo as franquias...');
                    $this->franchises->rebuild($target, $progress);
                }
                $after = $this->counts();
                // Entradas criadas porque uma franquia se dividiu: quais e para quantas pessoas.
                $result['new_entries'] = DB::table('franchise_lists as fl')->join('franchises as f', 'f.id', '=', 'fl.franchise_id')
                    ->where('fl.id', '>', $lastEntry)->groupBy('f.id', 'f.title')->orderByDesc(DB::raw('count(*)'))
                    ->get(['f.id', 'f.title', DB::raw('count(*) as people')])
                    ->map(fn ($row) => "{$row->title} (#{$row->id}): {$row->people} pessoa(s)")->all();
                foreach ($before as $table => $count) {
                    $result['counts'][$table] = [$count, $after[$table]];
                }
                if (! $apply) {
                    throw $rollback;
                }
                // Nada de bibliotecas, notas ou resenhas pode sumir: desfaz tudo se algum total cair. Subir
                // é normal: o recálculo cria as temporadas que faltavam nas entradas.
                foreach ($result['counts'] as $table => [$was, $is]) {
                    if ($is < $was) {
                        throw new RuntimeException("A troca diminuiria o total de {$table} ({$was} → {$is}); nada foi gravado.");
                    }
                }
            });
        } catch (RuntimeException $exception) {
            if ($exception !== $rollback) {
                throw $exception;
            }
        }

        return $result;
    }

    /** Um anime já importado da fonte nova sai do caminho se ninguém o usa. */
    private function removeUnreferenced(Anime $anime): bool
    {
        $used = DB::table('anime_lists')->where('anime_id', $anime->id)->exists()
            || DB::table('catalog_favorites')->where('anime_id', $anime->id)->exists()
            || DB::table('franchise_lists')->where('franchise_id', $anime->franchise_id)->exists();
        if ($used) {
            return false;
        }
        $franchiseId = $anime->franchise_id;
        $anime->delete();
        if ($franchiseId !== null && ! DB::table('animes')->where('franchise_id', $franchiseId)->exists()) {
            DB::table('franchises')->where('id', $franchiseId)->delete();
        }

        return true;
    }

    /** @param array<int, int> $switched anime => linha da área de preparo */
    private function replaceRelations(string $target, array $switched): void
    {
        $ids = array_keys($switched);
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('anime_relations')->whereIn('anime_id', $chunk)->delete();
            DB::table('anime_relations')->whereIn('related_anime_id', $chunk)->delete();
        }
        $byExternal = DB::table('animes')->where('source', $target)->pluck('id', 'external_id')->all();
        // No TMDB uma série longa tem várias temporadas que o catálogo atual pode ter como um anime só
        // (NARUTO: 5 temporadas, 1 anime). Uma relação para uma temporada sem par vai para a temporada
        // pareada mais próxima da mesma série, para a franquia não se partir.
        $seasonsByShow = [];
        if ($target === 'tmdb') {
            foreach ($byExternal as $externalId => $animeId) {
                if ((int) $externalId % 10 === 2) {
                    $decoded = TmdbId::decode((int) $externalId);
                    $seasonsByShow[$decoded['id']][$decoded['season']] = $animeId;
                }
            }
        }
        $resolve = function (int $externalId) use ($byExternal, $seasonsByShow): ?int {
            if (isset($byExternal[$externalId])) {
                return (int) $byExternal[$externalId];
            }
            if ($externalId % 10 !== 2 || $seasonsByShow === []) {
                return null;
            }
            $decoded = TmdbId::decode($externalId);
            $present = $seasonsByShow[$decoded['id']] ?? [];
            if ($present === []) {
                return null;
            }
            $closest = array_keys($present)[0];
            foreach (array_keys($present) as $number) {
                if (abs($number - $decoded['season']) < abs($closest - $decoded['season'])) {
                    $closest = $number;
                }
            }

            return (int) $present[$closest];
        };
        $rows = [];
        foreach (CatalogStaging::whereIn('id', array_values($switched))->get(['id', 'external_id', 'relations']) as $staging) {
            $from = $byExternal[$staging->external_id] ?? null;
            foreach ($staging->relations as $relation) {
                $to = $resolve((int) $relation['external_id']);
                if ($from !== null && $to !== null && $from !== $to) {
                    $rows[$from.'|'.$to.'|'.$relation['relation_type']] = ['anime_id' => $from, 'related_anime_id' => $to, 'relation_type' => $relation['relation_type'], 'created_at' => now(), 'updated_at' => now()];
                }
            }
        }
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            DB::table('anime_relations')->insert($chunk);
        }
    }

    /** @param list<int> $animeIds */
    private function moveFranchisesAndCharacters(string $target, string $from, array $animeIds): void
    {
        foreach (array_chunk($animeIds, 500) as $chunk) {
            DB::table('franchises')->whereIn('id', DB::table('animes')->whereIn('id', $chunk)->select('franchise_id'))->update(['source' => $target]);
            $characters = DB::table('anime_character')->whereIn('anime_id', $chunk)->distinct()->pluck('character_id')->all();
            foreach (array_chunk($characters, 500) as $ids) {
                $ids = DB::table('characters')->whereIn('id', $ids)->where('source', $from)->pluck('id')->all();
                DB::table('characters')->whereIn('id', $ids)->update(['source' => $target]);
                DB::table('character_images')->whereIn('character_id', $ids)->delete();
                DB::table('descriptions')->where('describable_type', 'character')->whereIn('describable_id', $ids)->where('origin', 'provider')->delete();
            }
        }
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $counts = [];
        foreach (self::COUNTED as $table) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                $counts[$table] = DB::table($table)->count();
            }
        }
        // Temporadas sem nada próprio são criadas e apagadas pelo recálculo; as com nota, progresso ou
        // tier não podem sumir.
        $counts['anime_lists com registro próprio'] = DB::table('anime_lists')
            ->where(fn ($query) => $query->whereNotNull('score')->orWhereNotNull('progress')->orWhereNotNull('tier_id'))->count();

        return $counts;
    }
}
