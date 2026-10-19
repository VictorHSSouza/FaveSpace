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
     * Rebuild franchises for a source. Franchise IDs stay stable when possible.
     *
     * @param  (callable(string): void)|null  $onProgress
     * @return int Number of animes updated
     */
    public function rebuild(?string $source = null, ?callable $onProgress = null): int
    {
        $source ??= config('services.anime.provider');
        $progress = $onProgress ?? static fn (string $message) => null;

        $progress('Loading animes...');
        $animes = Anime::query()
            ->where('source', $source)
            ->get(['id', 'external_id', 'start_date', 'title', 'title_english', 'franchise_id']);

        if ($animes->isEmpty()) {
            return 0;
        }

        $ids = $animes->pluck('id')->map(fn ($id) => (int) $id)->all();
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
        $edges = DB::table('anime_relations')
            ->whereIn('relation_type', self::CONTINUITY_TYPES)
            ->whereIn('anime_id', $ids)
            ->get(['anime_id', 'related_anime_id', 'relation_type']);

        $prequelTargets = [];
        foreach ($edges as $edge) {
            $from = (int) $edge->anime_id;
            $to = (int) $edge->related_anime_id;
            if (! isset($idSet[$to])) {
                continue;
            }
            $union($from, $to);
            if ($edge->relation_type === 'PREQUEL') {
                $prequelTargets[$from] = true;
            }
        }

        $components = [];
        foreach ($ids as $id) {
            $components[$find($id)][] = $id;
        }

        $progress('Resolving '.count($components).' franchise component(s)...');
        $byId = $animes->keyBy('id');

        /** @var array<int, Franchise> $franchisesById */
        $franchisesById = Franchise::query()
            ->where('source', $source)
            ->get()
            ->keyBy('id')
            ->all();

        /** @var array<int, int> $memberCountByFranchise */
        $memberCountByFranchise = [];
        foreach ($animes as $anime) {
            if ($anime->franchise_id) {
                $fid = (int) $anime->franchise_id;
                $memberCountByFranchise[$fid] = ($memberCountByFranchise[$fid] ?? 0) + 1;
            }
        }

        $updates = 0;
        $touchedFranchiseIds = [];
        $now = now();
        $franchiseMetaUpdates = [];
        $animeIdsByFranchise = [];

        foreach ($components as $members) {
            $representativeId = $this->pickRepresentative($members, $byId, $prequelTargets);
            $representative = $byId->get($representativeId);

            $existingFranchiseIds = [];
            foreach ($members as $memberId) {
                $fid = $byId->get($memberId)?->franchise_id;
                if ($fid) {
                    $existingFranchiseIds[(int) $fid] = true;
                }
            }
            $existingFranchiseIds = array_keys($existingFranchiseIds);

            $franchise = null;
            if (count($existingFranchiseIds) === 1) {
                $franchise = $franchisesById[$existingFranchiseIds[0]] ?? null;
            } elseif ($existingFranchiseIds !== []) {
                usort($existingFranchiseIds, function (int $a, int $b) use ($memberCountByFranchise) {
                    return ($memberCountByFranchise[$b] ?? 0) <=> ($memberCountByFranchise[$a] ?? 0);
                });
                $franchise = $franchisesById[$existingFranchiseIds[0]] ?? null;
            }

            if (! $franchise) {
                $franchise = Franchise::query()->create([
                    'source' => $source,
                    'representative_anime_id' => $representativeId,
                    'title' => $representative?->title,
                    'title_english' => $representative?->title_english,
                ]);
                $franchisesById[$franchise->id] = $franchise;
            } else {
                $newTitle = $representative?->title ?? $franchise->title;
                $newTitleEnglish = $representative?->title_english ?? $franchise->title_english;
                if (
                    (int) $franchise->representative_anime_id !== $representativeId
                    || $franchise->title !== $newTitle
                    || $franchise->title_english !== $newTitleEnglish
                ) {
                    $franchiseMetaUpdates[$franchise->id] = [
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
                if ((int) ($byId->get($memberId)?->franchise_id) !== (int) $franchise->id) {
                    $needsAnimeUpdate = true;
                    break;
                }
            }

            if ($needsAnimeUpdate) {
                $animeIdsByFranchise[$franchise->id] = array_merge(
                    $animeIdsByFranchise[$franchise->id] ?? [],
                    $members
                );
                $updates += count($members);
            }

            $touchedFranchiseIds[$franchise->id] = true;
        }

        $progress('Updating franchise metadata ('.count($franchiseMetaUpdates).')...');
        foreach ($franchiseMetaUpdates as $franchiseId => $payload) {
            Franchise::query()->whereKey($franchiseId)->update($payload);
        }

        $progress('Updating anime franchise_id ('.count($animeIdsByFranchise).' group(s))...');
        foreach ($animeIdsByFranchise as $franchiseId => $memberIds) {
            foreach (array_chunk($memberIds, 500) as $chunk) {
                Anime::query()
                    ->whereIn('id', $chunk)
                    ->update(['franchise_id' => $franchiseId]);
            }
        }

        $progress('Syncing season stubs...');
        $franchiseIdsWithLists = FranchiseList::query()
            ->whereIn('franchise_id', array_keys($touchedFranchiseIds))
            ->distinct()
            ->pluck('franchise_id');

        foreach ($franchiseIdsWithLists as $franchiseId) {
            $this->syncSeasonStubsForFranchise((int) $franchiseId);
        }

        $progress('Cleaning orphan franchises...');
        Franchise::query()
            ->where('source', $source)
            ->whereDoesntHave('animes')
            ->whereDoesntHave('lists')
            ->whereDoesntHave('videos')
            ->delete();

        return $updates;
    }

    /**
     * @param  list<int>  $members
     * @param  \Illuminate\Support\Collection<int, Anime>  $byId
     * @param  array<int, true>  $prequelTargets
     */
    private function pickRepresentative(array $members, $byId, array $prequelTargets): int
    {
        $candidates = array_values(array_filter(
            $members,
            fn (int $id) => ! isset($prequelTargets[$id])
        ));

        if ($candidates === []) {
            $candidates = $members;
        }

        usort($candidates, function (int $a, int $b) use ($byId) {
            $animeA = $byId->get($a);
            $animeB = $byId->get($b);

            $dateA = $animeA?->start_date?->format('Y-m-d') ?? '9999-99-99';
            $dateB = $animeB?->start_date?->format('Y-m-d') ?? '9999-99-99';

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

    public function resolve(int $franchiseOrAnimeId, ?string $source = null): ?Franchise
    {
        $source ??= config('services.anime.provider');

        $franchise = Franchise::query()
            ->where('source', $source)
            ->whereKey($franchiseOrAnimeId)
            ->first();

        if ($franchise) {
            return $franchise;
        }

        $anime = Anime::query()
            ->where('source', $source)
            ->whereKey($franchiseOrAnimeId)
            ->first();

        if (! $anime?->franchise_id) {
            return null;
        }

        return Franchise::query()->find($anime->franchise_id);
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
                    AnimeList::query()->create([
                        'franchise_list_id' => $list->id,
                        'anime_id' => $animeId,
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
        $seasons = Anime::query()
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
