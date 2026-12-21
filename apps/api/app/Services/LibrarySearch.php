<?php

namespace App\Services;

use App\Models\AnimeList;
use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LibrarySearch
{
    public const LIST_SORTS = ['tier', 'title', 'status', 'score', 'started_at', 'completed_at', 'created_at', 'updated_at'];

    public const SEASON_SORTS = ['tier', 'title', 'status', 'score', 'progress', 'completed_at', 'created_at', 'updated_at'];

    public static function lists(User $viewer, int $ownerId, array $filters): Builder
    {
        $query = FranchiseList::visibleTo($viewer)->where('franchise_lists.user_id', $ownerId)
            ->withAvg('seasons as seasons_avg_score', 'score');
        if (isset($filters['q'])) {
            $query->whereHas('franchise', fn (Builder $franchises) => CatalogSearch::franchiseText($franchises, $filters['q']));
        }
        foreach (['visibility', 'favorite', 'franchise_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where('franchise_lists.'.$column, $filters[$column]);
            }
        }
        $score = 'COALESCE(franchise_lists.score, (SELECT ROUND(CAST(AVG(anime_lists.score) AS NUMERIC), 1) FROM anime_lists WHERE anime_lists.franchise_list_id = franchise_lists.id))';
        self::status($query, 'franchise_lists', $filters);
        QueryFilters::range($query, $score, $filters, 'score');

        $query->with('tier');
        if (isset($filters['tier_id'])) {
            $query->where($query->qualifyColumn('tier_id'), $filters['tier_id']);
        }
        if (($filters['sort'] ?? null) === 'tier') {
            TierService::sort($query, $query->getModel()->getTable(), $filters);

            return $query;
        }

        return QueryFilters::order($query, [
            'title' => '(SELECT '.QueryFilters::displayTitle('franchises').' FROM franchises WHERE franchises.id = franchise_lists.franchise_id)',
            'status' => '(SELECT anime_list_status.status FROM anime_list_status WHERE anime_list_status.id = franchise_lists.status_id)',
            'score' => $score, 'created_at' => 'franchise_lists.created_at', 'updated_at' => 'franchise_lists.updated_at',
            'started_at' => 'franchise_lists.started_at', 'completed_at' => 'franchise_lists.completed_at',
        ], $filters, 'updated_at', 'desc');
    }

    public static function seasons(User $viewer, int $ownerId, array $filters): Builder
    {
        $query = AnimeList::query()->whereHas('franchiseList', fn (Builder $lists) => $lists->visibleTo($viewer)->where('user_id', $ownerId))
            ->whereHas('anime', fn (Builder $animes) => $animes->forActiveProvider()->withoutHentai());
        if (isset($filters['q'])) {
            $query->whereHas('anime', function (Builder $animes) use ($filters): void {
                QueryFilters::text($animes, ['animes.title', 'animes.title_english', 'animes.title_japanese'], $filters['q']);
            });
        }
        foreach (['franchise_list_id', 'anime_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where('anime_lists.'.$column, $filters[$column]);
            }
        }
        if (isset($filters['franchise_id'])) {
            $query->whereHas('franchiseList', fn (Builder $lists) => $lists->where('franchise_id', $filters['franchise_id']));
        }
        self::status($query, 'anime_lists', $filters);
        QueryFilters::range($query, 'anime_lists.score', $filters, 'score');

        $query->with('tier');
        if (isset($filters['tier_id'])) {
            $query->where($query->qualifyColumn('tier_id'), $filters['tier_id']);
        }
        if (($filters['sort'] ?? null) === 'tier') {
            TierService::sort($query, $query->getModel()->getTable(), $filters);

            return $query;
        }

        return QueryFilters::order($query, [
            'title' => '(SELECT '.QueryFilters::displayTitle('animes').' FROM animes WHERE animes.id = anime_lists.anime_id)',
            'status' => '(SELECT anime_list_status.status FROM anime_list_status WHERE anime_list_status.id = anime_lists.status_id)',
            'score' => 'anime_lists.score', 'progress' => 'anime_lists.progress', 'completed_at' => 'anime_lists.completed_at',
            'created_at' => 'anime_lists.created_at', 'updated_at' => 'anime_lists.updated_at',
        ], $filters, 'updated_at', 'desc');
    }

    private static function status(Builder $query, string $table, array $filters): void
    {
        if (isset($filters['status_id'])) {
            $filters['status_id'] === 'none' ? $query->whereNull($table.'.status_id') : $query->where($table.'.status_id', $filters['status_id']);
        }
    }
}
