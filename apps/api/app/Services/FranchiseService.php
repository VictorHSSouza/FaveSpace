<?php

namespace App\Services;

use App\Models\Anime;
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
     * Rebuild franchise_id for all animes of a given source (or active provider).
     *
     * @return int Number of animes updated
     */
    public function rebuild(?string $source = null): int
    {
        $source ??= config('services.anime.provider');

        $animes = Anime::query()
            ->where('source', $source)
            ->get(['id', 'external_id', 'start_date']);

        if ($animes->isEmpty()) {
            return 0;
        }

        $ids = $animes->pluck('id')->all();
        $parent = [];
        foreach ($ids as $id) {
            $parent[(int) $id] = (int) $id;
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

        $edges = DB::table('anime_relations')
            ->whereIn('relation_type', self::CONTINUITY_TYPES)
            ->whereIn('anime_id', $ids)
            ->whereIn('related_anime_id', $ids)
            ->get(['anime_id', 'related_anime_id', 'relation_type']);

        $prequelTargets = [];

        foreach ($edges as $edge) {
            $from = (int) $edge->anime_id;
            $to = (int) $edge->related_anime_id;
            $union($from, $to);

            if ($edge->relation_type === 'PREQUEL') {
                $prequelTargets[$from] = true;
            }
        }

        $components = [];
        foreach ($ids as $id) {
            $root = $find((int) $id);
            $components[$root][] = (int) $id;
        }

        $byId = $animes->keyBy('id');
        $updates = 0;

        foreach ($components as $members) {
            $representative = $this->pickRepresentative($members, $byId, $prequelTargets);

            $affected = Anime::query()
                ->whereIn('id', $members)
                ->update(['franchise_id' => $representative]);

            $updates += $affected;
        }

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
}
