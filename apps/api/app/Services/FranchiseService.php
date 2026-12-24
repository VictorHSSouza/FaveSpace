<?php

namespace App\Services;

use App\Http\Resources\FranchiseResource;
use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\Character;
use App\Models\CollectionItem;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FranchiseService
{
    /** @var list<string> */
    private const CONTINUITY_TYPES = [
        'SEQUEL',
        'PREQUEL',
        'PARENT',
        'SIDE_STORY',
        'SPIN_OFF',
        'ALTERNATIVE',
        'SUMMARY',
        'COMPILATION',
        'CONTAINS',
    ];

    /**
     * Grupos de tipo na escolha do anime principal, do mais forte ao mais fraco: séries de TV, depois
     * séries lançadas só na internet (antes dos filmes; atrás da TV porque o tipo também cobre
     * comerciais e extras curtos), depois filmes; OVAs, especiais, clipes e sem tipo ficam por último.
     * Uma ONA de um episódio só não conta como série e fica com os últimos.
     *
     * @var list<list<string>>
     */
    private const REPRESENTATIVE_TYPE_GROUPS = [
        ['TV', 'TV_SHORT'],
        ['ONA'],
        ['MOVIE'],
    ];

    /** Relações em que o alvo deriva da origem ("A SPIN_OFF B": B é spin-off de A). */
    private const DERIVED_TYPES = ['SIDE_STORY', 'SPIN_OFF'];

    /** Formatos de série curta: um derivado nesses formatos é mini ou curta, nunca o anime principal. */
    private const SHORT_SERIES_TYPES = ['TV_SHORT', 'ONA'];

    /** Tipos que a página mostra como série; os fora da linha principal viram spin-offs e curtas. */
    private const SERIES_TYPES = ['TV', 'TV_SHORT', 'ONA'];

    /** Relações que formam a linha principal: continuações e versões alternativas (FMA e Brotherhood). */
    private const MAIN_LINE_TYPES = ['SEQUEL', 'PREQUEL', 'ALTERNATIVE'];

    /**
     * Rebuild franchises for a source. Franchise IDs stay stable when possible.
     *
     * Uses query-builder rows (not Eloquent) to keep memory low on large catalogs.
     *
     * @param  (callable(string): void)|null  $onProgress
     * @return int Number of animes updated
     */
    public function rebuild(?string $source = null, ?callable $onProgress = null, bool $dryRun = false): int
    {
        $source ??= config('services.anime.provider');
        $rollback = new RuntimeException('Dry run');
        $updates = 0;

        try {
            DB::transaction(function () use ($source, $onProgress, $dryRun, $rollback, &$updates): void {
                Franchise::where('source', $source)->orderBy('id')->lockForUpdate()->get(['id']);
                $before = $dryRun
                    ? DB::table('animes')->where('source', $source)->pluck('franchise_id', 'id')->all()
                    : [];

                $updates = $this->rebuildLocked($source, $onProgress, strict: ! $dryRun);

                if ($dryRun) {
                    $this->reportChanges($source, $before, $onProgress ?? static fn (string $message) => null);
                    throw $rollback;
                }
            });
        } catch (RuntimeException $exception) {
            if ($exception !== $rollback) {
                throw $exception;
            }
        }
        if (! $dryRun) {
            Character::refreshAdultOnly();
            Franchise::refreshListed();
            FilterOptions::forget();
        }

        return $updates;
    }

    /**
     * Relata, numa simulação, para qual franquia cada anime que mudou iria.
     *
     * @param  array<int, int|null>  $before  anime => franquia antes do recálculo
     * @param  callable(string): void  $progress
     */
    private function reportChanges(string $source, array $before, callable $progress): void
    {
        $after = DB::table('animes')->where('source', $source)->pluck('franchise_id', 'id')->all();
        $changed = array_keys(array_filter($after, fn ($franchiseId, $id) => (int) $franchiseId !== (int) ($before[$id] ?? 0), ARRAY_FILTER_USE_BOTH));
        if ($changed === []) {
            $progress('Simulação: nenhum anime mudaria de franquia.');

            return;
        }

        $animes = DB::table('animes')->whereIn('id', $changed)
            ->orderBy('start_date')->orderBy('id')
            ->get(['id', 'title', 'type', 'start_date', 'franchise_id']);
        $titles = DB::table('franchises')
            ->whereIn('id', array_unique([...$animes->pluck('franchise_id')->all(), ...array_map(fn ($id) => $before[$id], $changed)]))
            ->pluck('title', 'id');

        $progress('Simulação: '.count($changed).' anime(s) mudariam de franquia (nada foi gravado).');
        foreach ($animes->groupBy('franchise_id') as $franchiseId => $members) {
            $origins = $members->map(fn ($anime) => $titles[$before[$anime->id]] ?? 'sem franquia')->unique()->implode(', ');
            $progress("→ {$titles[$franchiseId]} (#{$franchiseId}), vindo de {$origins}:");
            foreach ($members as $anime) {
                $year = $anime->start_date ? substr((string) $anime->start_date, 0, 4) : '?';
                $progress("    {$anime->title} ({$anime->type}, {$year})");
            }
        }
    }

    /**
     * Cortes e separações de config/franchise_splits.php para o provider, já com ids locais.
     *
     * @param  array<int, int>  $idByExternal
     * @param  callable(string): void  $progress
     * @return array{cuts: array<string, string>, separate: list<array{int, int, string}>}
     */
    private function configuredSplits(string $source, array $idByExternal, callable $progress): array
    {
        $splits = ['cuts' => [], 'separate' => []];
        foreach (['cuts', 'separate'] as $kind) {
            foreach (config("franchise_splits.{$source}.{$kind}", []) as [$first, $second, $reason]) {
                $firstId = $idByExternal[$first] ?? null;
                $secondId = $idByExternal[$second] ?? null;
                if ($firstId === null || $secondId === null) {
                    $progress("Anime fora do catálogo em franchise_splits ({$kind}): {$reason}");

                    continue;
                }
                if ($kind === 'cuts') {
                    $splits['cuts'][self::pairKey($firstId, $secondId)] = $reason;
                } else {
                    $splits['separate'][] = [$firstId, $secondId, $reason];
                }
            }
        }

        return $splits;
    }

    private static function pairKey(int $first, int $second): string
    {
        return min($first, $second).':'.max($first, $second);
    }

    private function rebuildLocked(?string $source, ?callable $onProgress, bool $strict = true): int
    {
        $source ??= config('services.anime.provider');
        $progress = $onProgress ?? static fn (string $message) => null;

        $progress('Loading animes...');
        /** @var array<int, object{id:int,external_id:?int,type:?string,episodes:?int,start_date:?string,title:?string,title_english:?string,franchise_id:?int}> $byId */
        $byId = [];
        $ids = [];
        $memberCountByFranchise = [];

        foreach (
            DB::table('animes')
                ->where('source', $source)
                ->orderBy('id')
                ->select(['id', 'external_id', 'type', 'episodes', 'start_date', 'title', 'title_english', 'franchise_id'])
                ->cursor() as $row
        ) {
            $id = (int) $row->id;
            $byId[$id] = $row;
            $ids[] = $id;
            if ($row->franchise_id) {
                $fid = (int) $row->franchise_id;
                $memberCountByFranchise[$fid] = ($memberCountByFranchise[$fid] ?? 0) + 1;
            }
        }

        if ($ids === []) {
            return 0;
        }

        $idSet = array_fill_keys($ids, true);
        $parent = [];
        foreach ($ids as $id) {
            $parent[$id] = $id;
        }

        $find = function (int $x) use (&$parent, &$find): int {
            if ($parent[$x] !== $x) {
                $parent[$x] = $find($parent[$x]);
            }

            return $parent[$x];
        };

        $union = function (int $a, int $b) use (&$parent, $find): void {
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[$rb] = $ra;
            }
        };

        $idByExternal = [];
        foreach ($byId as $id => $row) {
            if ($row->external_id !== null) {
                $idByExternal[(int) $row->external_id] = $id;
            }
        }
        $splits = $this->configuredSplits($source, $idByExternal, $progress);

        $progress('Loading continuity relations...');
        /** @var array<int, list<int>> $summaries anime => os que ele resume (alvo de um SUMMARY) */
        $summaries = [];
        /** @var array<int, list<int>> $derivedFrom anime => as obras de que ele deriva (PARENT, SIDE_STORY, SPIN_OFF) */
        $derivedFrom = [];
        /** @var array<int, true> $hasSequels animes com continuação ou anterior (SEQUEL/PREQUEL) */
        $hasSequels = [];
        /** @var array<int, array<int, true>> $sequelsOf anime => as continuações diretas dele */
        $sequelsOf = [];
        $usedCuts = [];
        foreach (
            DB::table('anime_relations as r')
                ->join('animes as a', 'a.id', '=', 'r.anime_id')
                ->where('a.source', $source)
                ->whereIn('r.relation_type', self::CONTINUITY_TYPES)
                ->select(['r.anime_id', 'r.related_anime_id', 'r.relation_type'])
                ->cursor() as $edge
        ) {
            $from = (int) $edge->anime_id;
            $to = (int) $edge->related_anime_id;
            if (! isset($idSet[$to])) {
                continue;
            }
            $pair = self::pairKey($from, $to);
            if (isset($splits['cuts'][$pair])) {
                $usedCuts[$pair] = true;

                continue;
            }
            $union($from, $to);
            if ($edge->relation_type === 'SUMMARY') {
                $summaries[$to][] = $from;
            }
            // "A PARENT B": A deriva de B. "A SIDE_STORY B" e "A SPIN_OFF B": B deriva de A.
            if ($edge->relation_type === 'PARENT') {
                $derivedFrom[$from][] = $to;
            } elseif (in_array($edge->relation_type, self::DERIVED_TYPES, true)) {
                $derivedFrom[$to][] = $from;
            } elseif ($edge->relation_type === 'SEQUEL' || $edge->relation_type === 'PREQUEL') {
                $hasSequels[$from] = $hasSequels[$to] = true;
                // "A SEQUEL B": B continua A. "A PREQUEL B": A continua B.
                [$earlier, $later] = $edge->relation_type === 'SEQUEL' ? [$from, $to] : [$to, $from];
                $sequelsOf[$earlier][$later] = true;
            }
        }
        unset($idSet);
        foreach (config("franchise_splits.{$source}.web_extras", []) as [$extra]) {
            unset($sequelsOf[$idByExternal[$extra] ?? 0]);
        }

        foreach (array_diff_key($splits['cuts'], $usedCuts) as $reason) {
            $progress("Corte sem relação no catálogo: {$reason}");
        }
        $together = [];
        foreach ($splits['separate'] as [$first, $second, $reason]) {
            if ($find($first) === $find($second)) {
                $together[] = $reason;
            }
        }
        if ($together !== [] && ! $strict) {
            $progress('Atenção, continuariam juntas: '.implode('; ', $together));
        } elseif ($together !== []) {
            throw new RuntimeException('Franquias que deveriam ficar separadas continuam juntas: '.implode('; ', $together)
                .'. Acrescente o corte em config/franchise_splits.php (veja anime:rebuild-franchises --dry-run).');
        }

        $components = [];
        $componentForAnime = [];
        $firstMemberByFranchise = [];
        foreach ($ids as $id) {
            $component = $find($id);
            $components[$component][] = $id;
            $componentForAnime[$id] = $component;
            if ($byId[$id]->franchise_id) {
                $firstMemberByFranchise[$byId[$id]->franchise_id] ??= $id;
            }
        }
        unset($ids, $parent);

        $progress('Resolving '.count($components).' franchise component(s)...');

        /** @var array<int, object{id:int,representative_anime_id:?int,title:?string,title_english:?string}> $franchisesById */
        $franchisesById = [];
        foreach (
            DB::table('franchises')
                ->where('source', $source)
                ->select(['id', 'representative_anime_id', 'title', 'title_english'])
                ->cursor() as $row
        ) {
            $franchisesById[(int) $row->id] = $row;
        }

        $updates = 0;
        $representativeChanges = 0;
        $touchedFranchiseIds = [];
        $now = now();
        $franchiseMetaUpdates = [];
        $animeIdsByFranchise = [];
        $destinationsByFranchise = [];
        $homeComponent = [];
        foreach ($franchisesById as $id => $existing) {
            $homeComponent[$id] = $componentForAnime[$existing->representative_anime_id]
                ?? $componentForAnime[$firstMemberByFranchise[$id] ?? 0] ?? null;
        }

        foreach ($components as $component => $members) {
            $representativeId = $this->pickRepresentative($members, $byId, $summaries, $derivedFrom, $hasSequels, $sequelsOf);
            $representative = $byId[$representativeId] ?? null;

            $existingFranchiseIds = [];
            foreach ($members as $memberId) {
                $fid = $byId[$memberId]->franchise_id ?? null;
                if ($fid && ($homeComponent[$fid] ?? null) === $component) {
                    $existingFranchiseIds[(int) $fid] = true;
                }
            }
            $existingFranchiseIds = array_keys($existingFranchiseIds);

            $franchise = null;
            $franchiseId = null;
            if (count($existingFranchiseIds) === 1) {
                $franchiseId = $existingFranchiseIds[0];
                $franchise = $franchisesById[$franchiseId] ?? null;
            } elseif ($existingFranchiseIds !== []) {
                usort($existingFranchiseIds, function (int $a, int $b) use ($memberCountByFranchise) {
                    return (($memberCountByFranchise[$b] ?? 0) <=> ($memberCountByFranchise[$a] ?? 0)) ?: $a <=> $b;
                });
                $franchiseId = $existingFranchiseIds[0];
                $franchise = $franchisesById[$franchiseId] ?? null;
            }

            if (! $franchise) {
                $franchiseId = (int) DB::table('franchises')->insertGetId([
                    'source' => $source,
                    'representative_anime_id' => $representativeId,
                    'title' => $representative->title ?? null,
                    'title_english' => $representative->title_english ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $franchise = (object) [
                    'id' => $franchiseId,
                    'representative_anime_id' => $representativeId,
                    'title' => $representative->title ?? null,
                    'title_english' => $representative->title_english ?? null,
                ];
                $franchisesById[$franchiseId] = $franchise;
            } else {
                $franchiseId = (int) $franchise->id;
                $newTitle = $representative->title ?? $franchise->title;
                $newTitleEnglish = $representative->title_english ?? $franchise->title_english;
                if ((int) $franchise->representative_anime_id !== $representativeId) {
                    $representativeChanges++;
                }
                if (
                    (int) $franchise->representative_anime_id !== $representativeId
                    || $franchise->title !== $newTitle
                    || $franchise->title_english !== $newTitleEnglish
                ) {
                    $franchiseMetaUpdates[$franchiseId] = [
                        'representative_anime_id' => $representativeId,
                        'title' => $newTitle,
                        'title_english' => $newTitleEnglish,
                        'updated_at' => $now,
                    ];
                    $franchise->representative_anime_id = $representativeId;
                    $franchise->title = $newTitle;
                    $franchise->title_english = $newTitleEnglish;
                }
            }

            $needsAnimeUpdate = false;
            foreach ($members as $memberId) {
                if ($oldId = $byId[$memberId]->franchise_id) {
                    $destinationsByFranchise[$oldId][$franchiseId] = true;
                }
            }
            foreach ($members as $memberId) {
                if ((int) ($byId[$memberId]->franchise_id ?? 0) !== $franchiseId) {
                    $needsAnimeUpdate = true;
                    break;
                }
            }

            if ($needsAnimeUpdate) {
                $animeIdsByFranchise[$franchiseId] = array_merge(
                    $animeIdsByFranchise[$franchiseId] ?? [],
                    $members
                );
                $updates += count($members);
            }

            $touchedFranchiseIds[$franchiseId] = true;
        }

        unset($components, $byId, $franchisesById, $memberCountByFranchise, $summaries, $derivedFrom, $hasSequels, $sequelsOf);

        $progress("Representative changed in {$representativeChanges} franchise(s).");
        $progress('Updating franchise metadata ('.count($franchiseMetaUpdates).')...');
        foreach ($franchiseMetaUpdates as $franchiseId => $payload) {
            DB::table('franchises')->where('id', $franchiseId)->update($payload);
        }
        unset($franchiseMetaUpdates);

        $progress('Updating anime franchise_id ('.count($animeIdsByFranchise).' group(s))...');
        foreach ($animeIdsByFranchise as $franchiseId => $memberIds) {
            foreach (array_chunk($memberIds, 500) as $chunk) {
                DB::table('animes')
                    ->whereIn('id', $chunk)
                    ->update(['franchise_id' => $franchiseId]);
            }
        }
        unset($animeIdsByFranchise);

        foreach ($destinationsByFranchise as $oldId => $destinations) {
            if (count($destinations) === 1 && ! isset($destinations[$oldId])) {
                $this->transferFranchiseFavorites((int) $oldId, (int) array_key_first($destinations));
                $this->transferUserChoices('hidden_review_franchises', (int) $oldId, (int) array_key_first($destinations));
                $this->transferUserChoices('discover_dismissals', (int) $oldId, (int) array_key_first($destinations));
                $this->transferCollectionItems((int) $oldId, (int) array_key_first($destinations));
                $this->transferReferences((int) $oldId, (int) array_key_first($destinations));
            }
        }

        $progress('Moving seasons that changed franchise...');
        $this->reconcileForeignSeasons();

        $progress('Syncing season stubs...');
        if (DB::table('franchise_lists')->exists()) {
            $listFranchiseIds = DB::table('franchise_lists')
                ->distinct()
                ->pluck('franchise_id');

            foreach ($listFranchiseIds as $franchiseId) {
                if (isset($touchedFranchiseIds[(int) $franchiseId])) {
                    $this->syncSeasonStubsForFranchise((int) $franchiseId);
                }
            }
        }
        unset($touchedFranchiseIds);

        $progress('Cleaning orphan franchises...');
        DB::table('franchises')
            ->where('source', $source)
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('animes')
                    ->whereColumn('animes.franchise_id', 'franchises.id');
            })
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('franchise_lists')
                    ->whereColumn('franchise_lists.franchise_id', 'franchises.id');
            })
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('anime_videos')
                    ->whereColumn('anime_videos.franchise_id', 'franchises.id');
            })
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))->from('catalog_favorites')
                    ->whereColumn('catalog_favorites.franchise_id', 'franchises.id');
            })
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))->from('collection_items')
                    ->whereColumn('collection_items.franchise_id', 'franchises.id');
            })
            ->delete();

        return $updates;
    }

    /**
     * Temporadas de uma entrada cujo anime foi para outra franquia. Quando todo o registro próprio
     * da entrada foi para uma mesma franquia (a entrada era, na prática, daquela obra), a entrada
     * inteira muda para ela, com nota, status e resenha. Fora isso, o stub sem registro próprio é
     * apagado e a temporada com registro vai para a entrada da pessoa na franquia nova, criada se
     * faltar; a nota e a resenha da franquia ficam na entrada antiga.
     */
    private function reconcileForeignSeasons(): void
    {
        $this->moveEntriesThatFollowTheirSeasons();

        $seasons = $this->foreignSeasons();
        if ($seasons->isEmpty()) {
            return;
        }

        $active = $this->seasonsWithActivity($seasons->pluck('id')->all());
        foreach ($seasons as $season) {
            if (! isset($active[$season->id])) {
                DB::table('anime_lists')->where('id', $season->id)->delete();

                continue;
            }

            $targetListId = DB::table('franchise_lists')
                ->where('user_id', $season->user_id)
                ->where('franchise_id', $season->target_franchise_id)
                ->value('id');
            if ($targetListId === null) {
                $targetListId = DB::table('franchise_lists')->insertGetId([
                    'user_id' => $season->user_id,
                    'franchise_id' => $season->target_franchise_id,
                    'status_id' => $season->status_id ?? $season->list_status_id,
                    'visibility' => $season->visibility,
                    'is_public' => $season->visibility === 'public',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $existing = DB::table('anime_lists')
                ->where('franchise_list_id', $targetListId)
                ->where('anime_id', $season->anime_id)
                ->value('id');
            if ($existing !== null) {
                if (isset($this->seasonsWithActivity([(int) $existing])[(int) $existing])) {
                    DB::table('anime_lists')->where('id', $season->id)->delete();

                    continue;
                }
                DB::table('anime_lists')->where('id', $existing)->delete();
            }

            DB::table('anime_lists')->where('id', $season->id)->update(['franchise_list_id' => $targetListId]);
        }
    }

    /**
     * Temporadas cujo anime não é mais da franquia da entrada.
     *
     * @return Collection<int, object>
     */
    private function foreignSeasons(): Collection
    {
        return DB::table('anime_lists as al')
            ->join('franchise_lists as fl', 'fl.id', '=', 'al.franchise_list_id')
            ->join('animes as a', 'a.id', '=', 'al.anime_id')
            ->whereColumn('a.franchise_id', '<>', 'fl.franchise_id')
            ->orderBy('al.id')
            ->get([
                'al.id', 'al.anime_id', 'al.franchise_list_id', 'al.status_id', 'fl.user_id',
                'fl.status_id as list_status_id', 'fl.visibility', 'a.franchise_id as target_franchise_id',
            ]);
    }

    /**
     * Uma entrada cujo registro próprio foi todo para uma mesma franquia nova (nada ficou na antiga)
     * muda de franquia por inteiro, desde que a pessoa ainda não tenha uma entrada nela. É o caso de
     * uma entrada de One Piece numa franquia que misturava Dragon Ball e One Piece.
     *
     * Sem registro próprio em nenhuma temporada, nada diz qual obra a pessoa acompanhava; a entrada
     * segue a parte com o anime mais popular do catálogo (uma entrada de Neverland numa franquia
     * que misturava Neverland e NIGHT HEAD fica com Neverland).
     */
    private function moveEntriesThatFollowTheirSeasons(): void
    {
        $foreign = $this->foreignSeasons();
        if ($foreign->isEmpty()) {
            return;
        }

        foreach ($foreign->groupBy('franchise_list_id') as $listId => $seasons) {
            $active = $this->seasonsWithActivity($seasons->pluck('id')->all());
            $targets = $seasons->filter(fn ($season) => isset($active[$season->id]))
                ->pluck('target_franchise_id')->unique();
            if ($targets->count() > 1) {
                continue;
            }

            $staying = DB::table('anime_lists')->where('franchise_list_id', $listId)
                ->whereNotIn('id', $seasons->pluck('id'))->pluck('id')->all();
            if ($this->seasonsWithActivity($staying) !== []) {
                continue;
            }

            $first = $seasons->first();
            $target = $targets->isNotEmpty()
                ? (int) $targets->first()
                : $this->mostPopularFranchiseOf((int) $listId);
            if ($target === null || $target === (int) DB::table('franchise_lists')->where('id', $listId)->value('franchise_id')) {
                continue;
            }
            $taken = DB::table('franchise_lists')->where('user_id', $first->user_id)
                ->where('franchise_id', $target)->exists();
            if (! $taken) {
                DB::table('franchise_lists')->where('id', $listId)->update(['franchise_id' => $target]);
            }
        }
    }

    /**
     * Franquia atual do anime mais popular entre as temporadas da entrada.
     */
    private function mostPopularFranchiseOf(int $listId): ?int
    {
        $franchiseId = DB::table('anime_lists as al')
            ->join('animes as a', 'a.id', '=', 'al.anime_id')
            ->where('al.franchise_list_id', $listId)
            ->whereNotNull('a.franchise_id')
            ->orderByRaw('a.popularity desc nulls last')
            ->orderBy('a.id')
            ->value('a.franchise_id');

        return $franchiseId === null ? null : (int) $franchiseId;
    }

    /**
     * Temporadas com registro próprio: nota, progresso, tier, resenha, notas por critério ou um
     * status diferente do que o stub herda da entrada (nenhum, ou concluído com a franquia).
     *
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    private function seasonsWithActivity(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $completedStatusId = AnimeListStatus::query()->where('status', 'Completed')->value('id');
        $active = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = DB::table('anime_lists as al')
                ->join('franchise_lists as fl', 'fl.id', '=', 'al.franchise_list_id')
                ->whereIn('al.id', $chunk)
                ->get(['al.id', 'al.score', 'al.progress', 'al.tier_id', 'al.status_id', 'fl.status_id as list_status_id']);
            foreach ($rows as $row) {
                $inherited = (int) $row->list_status_id === (int) $completedStatusId ? $completedStatusId : null;
                if (
                    $row->score !== null || $row->progress !== null || $row->tier_id !== null
                    || ($row->status_id !== null && (int) $row->status_id !== (int) $inherited)
                ) {
                    $active[(int) $row->id] = true;
                }
            }
            // review_publications não conta: toda temporada tem uma, só com a visibilidade do histórico.
            foreach (['anime_list_reviews', 'anime_list_scores'] as $table) {
                foreach (DB::table($table)->whereIn('anime_list_id', $chunk)->distinct()->pluck('anime_list_id') as $id) {
                    $active[(int) $id] = true;
                }
            }
        }

        return $active;
    }

    /**
     * Uma escolha por pessoa e franquia (resenhas escondidas, "Não tenho interesse" do Explorar) feita
     * numa das franquias unidas continua valendo na que ficou.
     */
    private function transferUserChoices(string $tableName, int $sourceId, int $destinationId): void
    {
        $table = fn () => DB::table($tableName);
        $table()->where('franchise_id', $sourceId)
            ->whereIn('user_id', $table()->where('franchise_id', $destinationId)->select('user_id'))->delete();
        $table()->where('franchise_id', $sourceId)->update(['franchise_id' => $destinationId]);
    }

    /**
     * Os itens de coleção seguem a franquia que ficou. Numa coleção que tinha as duas, fica o item que
     * vinha antes na ordem, com as notas dos dois, e as posições são refeitas sem buracos.
     */
    private function transferCollectionItems(int $sourceId, int $destinationId): void
    {
        $duplicated = DB::table('collection_items')->where('franchise_id', $sourceId)
            ->whereIn('collection_id', DB::table('collection_items')->where('franchise_id', $destinationId)->select('collection_id'))
            ->orderBy('collection_id')->pluck('collection_id');

        foreach ($duplicated as $collectionId) {
            $items = fn () => DB::table('collection_items')->where('collection_id', $collectionId)->orderBy('position')->orderBy('id');
            [$kept, $removed] = $items()->whereIn('franchise_id', [$sourceId, $destinationId])->get()->all();
            DB::table('collection_items')->where('id', $removed->id)->delete();
            DB::table('collection_items')->where('id', $kept->id)
                ->update(['franchise_id' => $destinationId, 'note' => $this->mergedNote($kept->note, $removed->note)]);

            foreach ($items()->get(['id', 'position']) as $index => $item) {
                if ((int) $item->position !== $index + 1) {
                    DB::table('collection_items')->where('id', $item->id)->update(['position' => $index + 1]);
                }
            }
        }

        DB::table('collection_items')->where('franchise_id', $sourceId)->update(['franchise_id' => $destinationId]);
    }

    /**
     * Eventos do feed e animes enviados em mensagens apontam para a franquia que ficou. Sem isso, o
     * evento perderia a franquia ao apagar a antiga e a mensagem mostraria o anime como indisponível.
     */
    private function transferReferences(int $sourceId, int $destinationId): void
    {
        DB::table('feed_events')->where('franchise_id', $sourceId)->update(['franchise_id' => $destinationId]);
        DB::table('messages')->where('attachment_type', 'franchise')->where('attachment_id', $sourceId)
            ->update(['attachment_id' => $destinationId]);
    }

    /** As duas notas juntas quando cabem no limite da coluna; senão, a do item que ficou. */
    private function mergedNote(?string $kept, ?string $removed): ?string
    {
        $notes = array_values(array_unique(array_filter([$kept, $removed], fn (?string $note): bool => filled($note))));
        if ($notes === []) {
            return null;
        }
        $merged = implode(' / ', $notes);

        return mb_strlen($merged) <= CollectionItem::NOTE_MAX_LENGTH ? $merged : $notes[0];
    }

    private function transferFranchiseFavorites(int $sourceId, int $destinationId): void
    {
        DB::table('catalog_favorites')->where('franchise_id', $sourceId)->orderBy('id')
            ->chunkById(100, function ($favorites) use ($destinationId): void {
                foreach ($favorites as $favorite) {
                    $existing = DB::table('catalog_favorites')->where('franchise_id', $destinationId)
                        ->where('user_id', $favorite->user_id)->first();
                    if ($existing) {
                        $sourceWins = [$favorite->created_at ?? '', $favorite->id] < [$existing->created_at ?? '', $existing->id];
                        if (! $sourceWins) {
                            DB::table('catalog_favorites')->where('id', $favorite->id)->delete();

                            continue;
                        }
                        DB::table('catalog_favorites')->where('id', $existing->id)->delete();
                    }
                    DB::table('catalog_favorites')->where('id', $favorite->id)->update(['franchise_id' => $destinationId]);
                }
            });
    }

    /**
     * Anime principal da franquia: no grupo de tipo mais forte presente (ver
     * REPRESENTATIVE_TYPE_GROUPS), o que estreou primeiro. Assim a primeira série de TV vence um
     * especial anterior a ela, um filme PREQUEL e uma prequela feita depois. Resumos (alvo de um
     * SUMMARY, como o filme que compila uma série) só entram quando a franquia não tem outro anime;
     * um SUMMARY cujo alvo tem mais episódios que a origem (uma prévia apontando para a série) é ignorado.
     * Uma série curta (TV curta ou web) sem continuações, derivada de outra candidata do mesmo grupo
     * (como o mini anime lançado antes da série), cede o lugar para ela. Com temporadas próprias, a
     * derivada é a série de verdade e a obra de origem é um extra.
     * Uma série da internet que estreou antes e continua na TV concorre junto com ela: a segunda
     * temporada na TV não passa na frente da primeira, lançada na internet. As exceções ficam em
     * web_extras, em config/franchise_splits.php.
     *
     * @param  list<int>  $members
     * @param  array<int, object>  $byId
     * @param  array<int, list<int>>  $summaries
     * @param  array<int, list<int>>  $derivedFrom
     * @param  array<int, true>  $hasSequels
     * @param  array<int, array<int, true>>  $sequelsOf
     */
    private function pickRepresentative(array $members, array $byId, array $summaries, array $derivedFrom = [], array $hasSequels = [], array $sequelsOf = []): int
    {
        $groupOf = function (int $id) use ($byId): int {
            $anime = $byId[$id];
            if ($anime->type === 'ONA' && (int) $anime->episodes === 1) {
                return count(self::REPRESENTATIVE_TYPE_GROUPS);
            }
            foreach (self::REPRESENTATIVE_TYPE_GROUPS as $index => $types) {
                if (in_array($anime->type ?? null, $types, true)) {
                    return $index;
                }
            }

            return count(self::REPRESENTATIVE_TYPE_GROUPS);
        };

        $isSummary = fn (int $id): bool => (bool) array_filter(
            $summaries[$id] ?? [],
            fn (int $original): bool => isset($byId[$original])
                && ($byId[$id]->episodes === null || $byId[$original]->episodes === null
                    || (int) $byId[$id]->episodes <= (int) $byId[$original]->episodes)
        );
        $originals = array_values(array_filter($members, fn (int $id): bool => ! $isSummary($id)));
        $groups = [];
        foreach ($originals ?: $members as $id) {
            $groups[$groupOf($id)][] = $id;
        }
        ksort($groups);
        $candidates = array_values(array_unique([
            ...reset($groups),
            ...(isset($groups[0]) ? $this->webSeriesContinuedOnTv($groups[1] ?? [], $groups[0], $byId, $sequelsOf) : []),
        ]));
        $inGroup = array_flip($candidates);
        $shortDerived = fn (int $id): bool => in_array($byId[$id]->type ?? null, self::SHORT_SERIES_TYPES, true)
            && ! isset($hasSequels[$id])
            && (bool) array_filter(
                $derivedFrom[$id] ?? [],
                fn (int $source): bool => $source !== $id && isset($inGroup[$source])
                    && ! in_array($id, $derivedFrom[$source] ?? [], true)
            );
        $candidates = array_values(array_filter($candidates, fn (int $id): bool => ! $shortDerived($id))) ?: $candidates;

        usort($candidates, function (int $a, int $b) use ($byId) {
            $animeA = $byId[$a] ?? null;
            $animeB = $byId[$b] ?? null;

            $dateA = $animeA?->start_date ? substr((string) $animeA->start_date, 0, 10) : '9999-99-99';
            $dateB = $animeB?->start_date ? substr((string) $animeB->start_date, 0, 10) : '9999-99-99';

            if ($dateA !== $dateB) {
                return $dateA <=> $dateB;
            }

            $extA = (int) ($animeA?->external_id ?? PHP_INT_MAX);
            $extB = (int) ($animeB?->external_id ?? PHP_INT_MAX);

            if ($extA !== $extB) {
                return $extA <=> $extB;
            }

            return $a <=> $b;
        });

        return $candidates[0];
    }

    /**
     * Séries da internet cuja continuação, direta ou por outras séries da internet, é uma série de TV
     * que estreou depois. Continuação sem data de estreia ainda não foi ao ar, então vem depois.
     *
     * @param  list<int>  $web
     * @param  list<int>  $tv
     * @param  array<int, object>  $byId
     * @param  array<int, array<int, true>>  $sequelsOf
     * @return list<int>
     */
    private function webSeriesContinuedOnTv(array $web, array $tv, array $byId, array $sequelsOf): array
    {
        $startOf = fn (int $id): string => $byId[$id]->start_date ? substr((string) $byId[$id]->start_date, 0, 10) : '9999-99-99';
        $reached = array_fill_keys($tv, true);
        $found = [];

        do {
            $added = false;
            foreach ($web as $id) {
                if (isset($reached[$id])) {
                    continue;
                }
                foreach (array_keys($sequelsOf[$id] ?? []) as $sequel) {
                    if (isset($reached[$sequel]) && $startOf($id) < $startOf($sequel)) {
                        $reached[$id] = $added = true;
                        $found[] = $id;
                        break;
                    }
                }
            }
        } while ($added);

        return $found;
    }

    public function resolve(int $franchiseId, ?string $source = null): ?Franchise
    {
        $source ??= config('services.anime.provider');

        return Franchise::query()
            ->where('source', $source)
            ->withoutHentai()
            ->whereKey($franchiseId)
            ->first();
    }

    /**
     * Franquias ligadas a esta por relação de continuidade entre membros (as que um corte de
     * config/franchise_splits.php separou), com o tipo da ligação do ponto de vista desta:
     * prequel, sequel ou related.
     *
     * @return list<array<string, mixed>>
     */
    public function relatedFranchises(Franchise $franchise): array
    {
        // Os membros vêm antes: o filtro pelas pontas da relação usa os índices de anime_relations.
        $members = DB::table('animes')->where('franchise_id', $franchise->id)->pluck('id')->all();
        $edges = DB::table('anime_relations as r')
            ->join('animes as a', 'a.id', '=', 'r.anime_id')
            ->join('animes as b', 'b.id', '=', 'r.related_anime_id')
            ->whereIn('r.relation_type', self::CONTINUITY_TYPES)
            ->whereColumn('a.franchise_id', '<>', 'b.franchise_id')
            ->where(fn ($query) => $query->whereIn('r.anime_id', $members)->orWhereIn('r.related_anime_id', $members))
            ->get(['a.franchise_id as from_franchise', 'b.franchise_id as to_franchise', 'r.relation_type']);

        // Tipo da ligação, visto daqui: a relação sai de um membro desta franquia ("a outra é o
        // PREQUEL") ou chega nele ("esta é o PREQUEL da outra", então a outra é a continuação).
        // Só anterior e continuação: PARENT, SIDE_STORY e afins ligam até crossovers e curtas
        // promocionais (Dragon Ball e One Piece pelos curtas de Annecy), e viram "related".
        $outgoing = ['PREQUEL' => 'prequel', 'SEQUEL' => 'sequel'];
        $incoming = ['PREQUEL' => 'sequel', 'SEQUEL' => 'prequel'];
        $priority = ['prequel' => 0, 'sequel' => 1, 'related' => 2];

        $relationByFranchise = [];
        foreach ($edges as $edge) {
            $fromHere = (int) $edge->from_franchise === $franchise->id;
            $other = (int) ($fromHere ? $edge->to_franchise : $edge->from_franchise);
            $relation = ($fromHere ? $outgoing : $incoming)[$edge->relation_type] ?? 'related';
            $current = $relationByFranchise[$other] ?? 'related';
            if (! isset($relationByFranchise[$other]) || $priority[$relation] < $priority[$current]) {
                $relationByFranchise[$other] = $relation;
            }
        }
        if ($relationByFranchise === []) {
            return [];
        }

        return Franchise::query()
            ->whereKey(array_keys($relationByFranchise))
            ->where('source', $franchise->source)
            ->withoutHentai()
            ->with('representative.images')
            ->get()
            ->map(fn (Franchise $related) => [
                'id' => $related->id,
                'title' => $related->title ?? $related->representative?->title,
                'title_english' => $related->title_english ?? $related->representative?->title_english,
                'image' => $related->representative?->coverImageUrl(),
                'type' => $related->representative?->type,
                'year' => $related->representative?->start_date?->year,
                'is_adult' => (bool) $related->representative?->is_adult,
                'relation' => $relationByFranchise[$related->id],
            ])
            ->sortBy([
                fn ($a, $b) => $priority[$a['relation']] <=> $priority[$b['relation']],
                fn ($a, $b) => ($a['year'] ?? PHP_INT_MAX) <=> ($b['year'] ?? PHP_INT_MAX),
            ])
            ->values()
            ->all();
    }

    /**
     * Ensure every franchise_list for this franchise has anime_list stubs for all seasons.
     */
    public function syncSeasonStubsForFranchise(int $franchiseId): void
    {
        if (! FranchiseList::query()->where('franchise_id', $franchiseId)->exists()) {
            return;
        }

        $animeIds = Anime::query()
            ->where('franchise_id', $franchiseId)
            ->pluck('id');

        if ($animeIds->isEmpty()) {
            return;
        }

        $completedStatusId = AnimeListStatus::query()
            ->where('status', 'Completed')
            ->value('id');

        // Só as entradas a que falta alguma temporada: conferir cada uma custava uma consulta por
        // pessoa com a franquia, a cada nota salva numa franquia concluída.
        FranchiseList::query()
            ->where('franchise_id', $franchiseId)
            ->whereExists(fn ($animes) => $animes->selectRaw('1')->from('animes')
                ->whereColumn('animes.franchise_id', 'franchise_lists.franchise_id')
                ->whereNotExists(fn ($seasons) => $seasons->selectRaw('1')->from('anime_lists')
                    ->whereColumn('anime_lists.franchise_list_id', 'franchise_lists.id')
                    ->whereColumn('anime_lists.anime_id', 'animes.id')))
            ->with('status')
            ->each(function (FranchiseList $list) use ($animeIds, $completedStatusId) {
                $existing = $list->seasons()->pluck('anime_id')->all();
                $missing = $animeIds->diff($existing);
                if ($missing->isEmpty()) {
                    return;
                }
                // Uma temporada nova só entra concluída se já tinha estreado quando a franquia foi
                // concluída; a que estreou depois (ou nem estreou) entra sem status.
                $releasedThen = $list->isCompleted()
                    ? array_flip(Anime::query()->whereKey($missing->all())->releasedBy(FranchiseListService::completionDate($list))->pluck('id')->all())
                    : [];

                foreach ($missing as $animeId) {
                    AnimeList::query()->firstOrCreate([
                        'franchise_list_id' => $list->id,
                        'anime_id' => $animeId,
                    ], [
                        'status_id' => isset($releasedThen[$animeId]) ? $completedStatusId : null,
                        'progress' => null,
                        'score' => null,
                    ]);
                }
            });
    }

    /**
     * Gêneros, tags e estúdios dos animes, como linhas simples em vez de modelos: uma franquia longa
     * tem centenas de ligações, e montar um modelo para cada uma custava mais do que a consulta.
     * O formato é o que `details` lê (`$tag->pivot->rank` e afins).
     *
     * @param  Collection<int, Anime>  $animes
     */
    /** O que um cartão do catálogo precisa (sem temporadas completas nem equipe). */
    public static function summaryRelations(): array
    {
        return [
            'representative.images',
            'animes' => fn ($query) => $query->without('approvedDescriptions')
                ->select(['id', 'franchise_id', 'source', 'score', 'episodes', 'popularity', 'start_date', 'end_date', 'season_year', 'is_adult']),
        ];
    }

    /**
     * Cartões do catálogo (formato de FranchiseResource) para estas franquias, na ordem pedida. Ficam de fora as que não
     * aparecem no catálogo (adultas, hentai ou de outra fonte).
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    public function summaries(array $ids, User $viewer): array
    {
        if ($ids === []) {
            return [];
        }
        $franchises = Franchise::query()->forActiveProvider()->withoutHentai()->whereKey($ids)
            ->withPublicFavoriteState($viewer)->with(self::summaryRelations())->get()->keyBy('id');
        $this->loadCatalogLabels($franchises->flatMap->animes);

        return collect($ids)->filter(fn (int $id) => $franchises->has($id))
            ->map(fn (int $id) => (new FranchiseResource($this->details($franchises[$id], withSeasons: false, withStaff: false)))->resolve(request()))
            ->values()->all();
    }

    public function loadCatalogLabels(Collection $animes): void
    {
        $ids = $animes->map(fn (Anime $anime) => $anime->getKey())->all();
        $rows = fn (string $table, string $pivot, string $key, array $columns, array $pivotColumns) => DB::table($pivot)
            ->join($table, "{$table}.id", '=', "{$pivot}.{$key}")->whereIn("{$pivot}.anime_id", $ids)
            ->get([...array_map(fn ($column) => "{$table}.{$column}", $columns), "{$pivot}.anime_id as pivot_anime_id", ...array_map(fn ($column) => "{$pivot}.{$column} as pivot_{$column}", $pivotColumns)])
            ->map(function (object $row) use ($pivotColumns): object {
                $row->pivot = (object) collect($pivotColumns)->mapWithKeys(fn ($column) => [$column => $row->{'pivot_'.$column}])->all();

                return $row;
            })
            ->groupBy('pivot_anime_id');
        $labels = [
            'genres' => $ids === [] ? collect() : $rows('genres', 'anime_genre', 'genre_id', ['id', 'external_id', 'name', 'slug'], []),
            'tags' => $ids === [] ? collect() : $rows('tags', 'anime_tags', 'tag_id', ['id', 'external_id', 'name', 'category', 'is_adult'], ['rank', 'is_media_spoiler']),
            'studios' => $ids === [] ? collect() : $rows('studios', 'anime_studios', 'studio_id', ['id', 'external_id', 'name', 'is_animation_studio', 'url'], ['is_main']),
        ];
        foreach ($animes as $anime) {
            foreach ($labels as $relation => $byAnime) {
                $anime->setRelation($relation, collect($byAnime->get($anime->id, [])));
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function details(Franchise $franchise, bool $withSeasons = true, bool $withStaff = true): array
    {
        $seasons = $franchise->relationLoaded('animes') ? $franchise->animes : Anime::query()
            ->where('franchise_id', $franchise->id)
            ->with(['images', 'genres', 'studios', 'tags', 'staff'])
            ->orderByRaw('start_date is null')
            ->orderBy('start_date')
            ->orderBy('external_id')
            ->orderBy('id')
            ->get();

        $representative = $franchise->relationLoaded('representative')
            ? $franchise->representative
            : $franchise->representative()->with('images')->first();

        if ($representative && ! $representative->relationLoaded('images')) {
            $fromSeason = $seasons->firstWhere('id', $representative->id);
            $representative->setRelation(
                'images',
                $fromSeason?->images ?? $representative->images()->get()
            );
        }

        $genres = $seasons
            ->flatMap(fn (Anime $anime) => $anime->genres)
            ->unique('id')
            ->sortBy('name')
            ->values()
            ->map(fn ($genre) => [
                'id' => $genre->id,
                'external_id' => $genre->external_id,
                'name' => $genre->name,
                'slug' => $genre->slug,
            ]);

        $tagsById = [];
        foreach ($seasons as $anime) {
            foreach ($anime->tags as $tag) {
                if ($tag->is_adult) {
                    continue;
                }
                $id = (int) $tag->id;
                $rank = (int) ($tag->pivot->rank ?? 0);
                if (! isset($tagsById[$id]) || $rank > (int) ($tagsById[$id]['rank'] ?? 0)) {
                    $tagsById[$id] = [
                        'id' => $tag->id,
                        'external_id' => $tag->external_id,
                        'name' => $tag->name,
                        'category' => $tag->category,
                        'rank' => $rank,
                        'is_media_spoiler' => (bool) $tag->pivot->is_media_spoiler,
                        'is_adult' => (bool) $tag->is_adult,
                    ];
                }
            }
        }
        $tags = collect($tagsById)->sortByDesc('rank')->values();

        $studiosById = [];
        foreach ($seasons as $anime) {
            foreach ($anime->studios as $studio) {
                $id = (int) $studio->id;
                $isMain = (bool) $studio->pivot->is_main;
                if (! isset($studiosById[$id])) {
                    $studiosById[$id] = [
                        'id' => $studio->id,
                        'external_id' => $studio->external_id,
                        'name' => $studio->name,
                        'is_animation_studio' => (bool) $studio->is_animation_studio,
                        'url' => $studio->url,
                        'is_main' => $isMain,
                    ];
                } elseif ($isMain) {
                    $studiosById[$id]['is_main'] = true;
                }
            }
        }
        $studios = collect($studiosById)
            ->sort(function (array $a, array $b) {
                if ($a['is_main'] !== $b['is_main']) {
                    return $b['is_main'] <=> $a['is_main'];
                }

                return strcasecmp((string) $a['name'], (string) $b['name']);
            })
            ->values();

        $staffById = [];
        if ($withStaff) {
            foreach ($seasons as $anime) {
                foreach ($anime->staff as $member) {
                    $id = (int) $member->id;
                    $role = (string) ($member->pivot->role ?? '');
                    if (! isset($staffById[$id])) {
                        $staffById[$id] = [
                            'id' => $member->id,
                            'external_id' => $member->external_id,
                            'name' => $member->name,
                            'roles' => $role !== '' ? [$role] : [],
                        ];
                    } elseif ($role !== '' && ! in_array($role, $staffById[$id]['roles'], true)) {
                        $staffById[$id]['roles'][] = $role;
                    }
                }
            }
        }
        $staff = collect($staffById)->sortBy('name')->values();

        $scores = $seasons->pluck('score')->filter(fn ($score) => $score !== null);
        $startDates = $seasons->pluck('start_date')->filter();
        $endDates = $seasons->pluck('end_date')->filter();
        $years = $seasons->pluck('season_year')->filter();

        $payload = [
            'franchise' => $franchise,
            'representative' => $representative,
            'genres' => $genres,
            'tags' => $tags,
            'studios' => $studios,
            'staff' => $withStaff ? $staff : collect(),
            'seasons_count' => $seasons->count(),
            'episodes_total' => (int) $seasons->sum(fn (Anime $anime) => (int) ($anime->episodes ?? 0)),
            'score_average' => $scores->isEmpty() ? null : round((float) $scores->avg(), 2),
            'popularity_max' => $seasons->pluck('popularity')->filter()->max(),
            'start_date' => $startDates->min()?->toDateString(),
            'end_date' => $endDates->max()?->toDateString(),
            'year_start' => $years->isEmpty() && $startDates->isEmpty()
                ? null
                : (int) ($years->min() ?? $startDates->min()?->year),
            'year_end' => $years->isEmpty() && $endDates->isEmpty() && $startDates->isEmpty()
                ? null
                : (int) ($years->max() ?? $endDates->max()?->year ?? $startDates->max()?->year),
            'is_adult' => $seasons->contains(fn (Anime $anime) => (bool) $anime->is_adult),
        ];

        if ($withSeasons) {
            $this->markSpinOffs($seasons, $franchise->representative_anime_id);
            $payload['seasons'] = $seasons;
        }

        return $payload;
    }

    /**
     * Marca em cada série (TV, TV curta, web) se ela está fora da linha principal da franquia: a
     * cadeia de continuações e versões alternativas que parte do anime principal. Ficam fora os
     * spin-offs e curtas que só se ligam à franquia como obra derivada (PARENT, SIDE_STORY,
     * SPIN_OFF...), mesmo quando têm continuações próprias. Filmes, OVAs e especiais não são marcados.
     *
     * @param  iterable<Anime|null>  $animes  da mesma franquia
     */
    public function markSpinOffs(iterable $animes, ?int $representativeId): void
    {
        $animes = collect($animes)->filter()->keyBy('id');
        if ($animes->isEmpty()) {
            return;
        }

        $neighbors = [];
        if ($representativeId !== null && $animes->has($representativeId)) {
            $ids = $animes->keys()->all();
            foreach (
                DB::table('anime_relations')
                    ->whereIn('anime_id', $ids)
                    ->whereIn('related_anime_id', $ids)
                    ->whereIn('relation_type', self::MAIN_LINE_TYPES)
                    ->get(['anime_id', 'related_anime_id']) as $edge
            ) {
                $neighbors[(int) $edge->anime_id][] = (int) $edge->related_anime_id;
                $neighbors[(int) $edge->related_anime_id][] = (int) $edge->anime_id;
            }
        }

        $mainLine = [];
        if ($representativeId !== null && $animes->has($representativeId)) {
            $mainLine[$representativeId] = true;
            $queue = [$representativeId];
            while ($queue !== []) {
                foreach ($neighbors[array_shift($queue)] ?? [] as $next) {
                    if (! isset($mainLine[$next])) {
                        $mainLine[$next] = true;
                        $queue[] = $next;
                    }
                }
            }
        }

        foreach ($animes as $id => $anime) {
            // Sem anime principal entre eles não há linha para comparar: nada vira spin-off.
            $anime->setAttribute('spin_off', $mainLine !== []
                && in_array($anime->type, self::SERIES_TYPES, true)
                && ! isset($mainLine[$id]));
        }
    }
}
