<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O painel "de todos os tempos" da biblioteca de uma pessoa: totais, notas e gêneros.
 * Só entram as franquias que o leitor pode ver; a nota é a efetiva (manual ou média das temporadas).
 */
class LibraryStats
{
    /** Gêneros devolvidos, dos mais frequentes para os menos. */
    public const TOP_GENRES = 12;

    /**
     * @return array{
     *     total: int, scored_count: int, average_score: float|null, perfect_count: int,
     *     score_histogram: list<array{score: int, count: int}>,
     *     statuses: list<array{id: int|null, name: string|null, count: int}>,
     *     genres: list<array{id: int, name: string, count: int, average_score: float|null}>,
     *     top_genre: string|null
     * }
     */
    public function for(User $viewer, User $owner): array
    {
        $lists = FranchiseList::visibleTo($viewer)->where('franchise_lists.user_id', $owner->id)
            ->select(['franchise_lists.id', 'franchise_lists.franchise_id', 'franchise_lists.score', 'franchise_lists.status_id'])
            ->withAvg('seasons', 'score')
            ->get();
        $scores = $lists->mapWithKeys(fn (FranchiseList $list) => [$list->franchise_id => $list->effectiveScore()]);
        $scored = $scores->filter(fn (?float $score) => $score !== null);
        $genres = $this->genres($scores);

        return [
            'total' => $lists->count(),
            'scored_count' => $scored->count(),
            'average_score' => $scored->isEmpty() ? null : round($scored->avg(), 2),
            'perfect_count' => $scored->filter(fn (float $score) => $score >= 10)->count(),
            'score_histogram' => $this->histogram($scored),
            'statuses' => $this->statuses($lists),
            'genres' => $genres,
            'top_genre' => $genres[0]['name'] ?? null,
        ];
    }

    /**
     * Quantas franquias caem em cada nota inteira de 1 a 10 (8,5 conta como 8).
     *
     * @param  Collection<int, float>  $scored
     * @return list<array{score: int, count: int}>
     */
    private function histogram(Collection $scored): array
    {
        $buckets = $scored->countBy(fn (float $score) => (int) max(1, min(10, floor($score))));

        return array_map(fn (int $score) => ['score' => $score, 'count' => (int) ($buckets[$score] ?? 0)], range(1, 10));
    }

    /**
     * @param  Collection<int, FranchiseList>  $lists
     * @return list<array{id: int|null, name: string|null, count: int}>
     */
    private function statuses(Collection $lists): array
    {
        $names = AnimeListStatus::query()->pluck('status', 'id');

        return $lists->countBy(fn (FranchiseList $list) => $list->status_id ?? 0)
            ->map(fn (int $count, int $id) => ['id' => $id ?: null, 'name' => $id ? ($names[$id] ?? null) : null, 'count' => $count])
            ->sortByDesc('count')->values()->all();
    }

    /**
     * Gêneros das franquias (pela união dos gêneros das suas temporadas no catálogo), com quantas
     * franquias têm o gênero e a nota média delas.
     *
     * @param  Collection<int, float|null>  $scores  nota efetiva por franchise_id
     * @return list<array{id: int, name: string, count: int, average_score: float|null}>
     */
    private function genres(Collection $scores): array
    {
        if ($scores->isEmpty()) {
            return [];
        }
        $animes = Anime::query()->forActiveProvider()->withoutHentai()
            ->whereIn('franchise_id', $scores->keys())->select('id');
        $pairs = DB::table('anime_genre')
            ->join('animes', 'animes.id', '=', 'anime_genre.anime_id')
            ->join('genres', 'genres.id', '=', 'anime_genre.genre_id')
            ->whereIn('anime_genre.anime_id', $animes)
            ->whereRaw('LOWER(genres.name) <> ?', ['hentai'])
            ->distinct()
            ->get(['animes.franchise_id', 'genres.id AS genre_id', 'genres.name AS genre_name']);

        return $pairs->groupBy('genre_id')->map(function (Collection $rows) use ($scores) {
            $genreScores = $rows->map(fn ($row) => $scores[$row->franchise_id])->filter(fn (?float $score) => $score !== null);

            return [
                'id' => (int) $rows->first()->genre_id,
                'name' => $rows->first()->genre_name,
                'count' => $rows->count(),
                'average_score' => $genreScores->isEmpty() ? null : round($genreScores->avg(), 2),
            ];
        })->sortBy([['count', 'desc'], ['name', 'asc']])->take(self::TOP_GENRES)->values()->all();
    }
}
