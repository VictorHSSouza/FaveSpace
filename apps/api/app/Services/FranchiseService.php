<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\Franchise;
use App\Models\FranchiseList;
use Illuminate\Support\Facades\DB;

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
     *
     * @var list<list<string>>
     */
    private const REPRESENTATIVE_TYPE_GROUPS = [
        ['TV', 'TV_SHORT'],
        ['ONA'],
        ['MOVIE'],
    ];

    /**
     * Rebuild franchises for a source. Franchise IDs stay stable when possible.
     *
     * Uses query-builder rows (not Eloquent) to keep memory low on large catalogs.
     *
     * @param  (callable(string): void)|null  $onProgress
     * @return int Number of animes updated
     */
    public function rebuild(?string $source = null, ?callable $onProgress = null): int
    {
        return DB::transaction(function () use ($source, $onProgress): int {
            Franchise::where('source', $source ?? config('services.anime.provider'))
                ->orderBy('id')->lockForUpdate()->get(['id']);

            return $this->rebuildLocked($source, $onProgress);
        });
    }

    private function rebuildLocked(?string $source, ?callable $onProgress): int
    {
        $source ??= config('services.anime.provider');
        $progress = $onProgress ?? static fn (string $message) => null;

        $progress('Loading animes...');
        /** @var array<int, object{id:int,external_id:?int,type:?string,start_date:?string,title:?string,title_english:?string,franchise_id:?int}> $byId */
        $byId = [];
        $ids = [];
        $memberCountByFranchise = [];

        foreach (
            DB::table('animes')
                ->where('source', $source)
                ->orderBy('id')
                ->select(['id', 'external_id', 'type', 'start_date', 'title', 'title_english', 'franchise_id'])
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

        $progress('Loading continuity relations...');
        /** @var array<int, list<int>> $prequelsOf anime => seus PREQUELs */
        $prequelsOf = [];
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
            $union($from, $to);
            if ($edge->relation_type === 'PREQUEL') {
                $prequelsOf[$from][] = $to;
            }
        }
        unset($idSet);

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
            $representativeId = $this->pickRepresentative($members, $byId, $prequelsOf);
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

        unset($components, $byId, $franchisesById, $memberCountByFranchise, $prequelsOf);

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
            }
        }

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
            ->delete();

        return $updates;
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
     * REPRESENTATIVE_TYPE_GROUPS), o que não tem PREQUEL dentro do próprio grupo e estreou primeiro.
     * Assim um especial anterior à série ou um filme PREQUEL dela não vira o principal.
     *
     * @param  list<int>  $members
     * @param  array<int, object>  $byId
     * @param  array<int, list<int>>  $prequelsOf
     */
    private function pickRepresentative(array $members, array $byId, array $prequelsOf): int
    {
        $groupOf = function (int $id) use ($byId): int {
            foreach (self::REPRESENTATIVE_TYPE_GROUPS as $index => $types) {
                if (in_array($byId[$id]->type ?? null, $types, true)) {
                    return $index;
                }
            }

            return count(self::REPRESENTATIVE_TYPE_GROUPS);
        };

        $groups = [];
        foreach ($members as $id) {
            $groups[$groupOf($id)][] = $id;
        }
        ksort($groups);
        $group = reset($groups);
        $inGroup = array_fill_keys($group, true);

        $candidates = array_values(array_filter(
            $group,
            fn (int $id): bool => ! array_filter($prequelsOf[$id] ?? [], fn (int $prequel): bool => isset($inGroup[$prequel]))
        ));

        if ($candidates === []) {
            $candidates = $group;
        }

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

        FranchiseList::query()
            ->where('franchise_id', $franchiseId)
            ->with('status')
            ->each(function (FranchiseList $list) use ($animeIds, $completedStatusId) {
                $existing = $list->seasons()->pluck('anime_id')->all();
                $missing = $animeIds->diff($existing);
                $statusId = $list->isCompleted() ? $completedStatusId : null;

                foreach ($missing as $animeId) {
                    AnimeList::query()->firstOrCreate([
                        'franchise_list_id' => $list->id,
                        'anime_id' => $animeId,
                    ], [
                        'status_id' => $statusId,
                        'progress' => null,
                        'score' => null,
                    ]);
                }
            });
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
            $payload['seasons'] = $seasons;
        }

        return $payload;
    }
}
