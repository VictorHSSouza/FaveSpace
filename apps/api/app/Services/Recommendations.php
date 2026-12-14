<?php

namespace App\Services;

use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Seções do Explorar: Para você, Porque você gostou de…, Da temporada e Em alta.
 *
 * A pontuação junta os gêneros e estúdios das notas altas da pessoa, quem ela segue (só as
 * entradas que ela pode ver), a popularidade e a atividade pública recente. Com pouca gente no
 * site, a popularidade pesa mais. Ficam de fora o que ela já tem, o que dispensou e o que o
 * catálogo esconde (adulto, hentai, outra fonte). Para você e Porque você gostou não repetem
 * itens entre si; Da temporada e Em alta também não.
 */
class Recommendations
{
    public const SECTION_SIZE = 12;

    /** Itens com o mesmo gênero principal numa seção, para variar. */
    private const PER_GENRE = 3;

    /** Populares que entram como candidatos, além das sugestões de quem a pessoa segue. */
    private const POOL = 400;

    /** Nota a partir da qual uma entrada conta como "gostei". */
    private const LIKED = 7.0;

    private const TRENDING_DAYS = 30;

    /** Listas que valem para todo mundo (populares, temporada, em alta) ficam guardadas por 10 minutos. */
    private const SHARED_TTL = 600;

    public function __construct(private FranchiseService $franchises) {}

    /**
     * @return list<array{key: string, source?: array<string, mixed>, items: list<array{franchise: array<string, mixed>, reason: array<string, mixed>}>}>
     */
    public function discover(User $viewer): array
    {
        $excluded = array_flip([
            ...DB::table('franchise_lists')->where('user_id', $viewer->id)->pluck('franchise_id')->all(),
            ...DB::table('discover_dismissals')->where('user_id', $viewer->id)->pluck('franchise_id')->all(),
        ]);
        $liked = $this->liked($viewer);
        $followed = $this->followed($viewer);
        $recent = $this->recentActivity();
        $popular = $this->popular(self::POOL);
        $seasonal = $this->seasonal();

        $candidates = array_diff_key($popular + array_fill_keys(array_keys($followed + $recent + $seasonal), 0), $excluded);
        $features = $this->features([...array_keys($candidates), ...array_keys($liked)]);
        $popularity = $this->popularityOf(array_keys($candidates)) + $popular;
        $taste = $this->taste($liked, $features);

        $used = [];
        $sections = [];
        $scored = $this->score($candidates, $features, $taste, $followed, $recent, $popularity, $viewer);
        $sections[] = ['key' => 'for_you', 'items' => $this->pick($scored, $features, $taste, $used)];

        if (($source = array_key_first($liked)) !== null && isset($features[$source])) {
            $similar = $this->similarTo($source, $candidates, $features, $popularity);
            $sections[] = ['key' => 'because', 'source_id' => $source, 'items' => $this->pick($similar, $features, $taste, $used)];
        }

        $used = [];
        $season = array_diff_key($seasonal, $excluded);
        arsort($season);
        $sections[] = ['key' => 'season', 'items' => $this->pick(
            array_map(fn () => ['reason' => ['type' => 'season']], $season), $features, $taste, $used,
        )];

        $trending = array_diff_key($recent, $excluded);
        arsort($trending);
        $sections[] = ['key' => 'trending', 'items' => $this->pick(
            array_map(fn (int $count) => ['reason' => ['type' => 'trending', 'count' => $count]], $trending), $features, $taste, $used,
        )];

        return $this->present(array_values(array_filter($sections, fn (array $section) => $section['items'] !== [])), $viewer);
    }

    /**
     * Populares de gêneros variados para o primeiro acesso.
     *
     * @return list<array<string, mixed>>
     */
    public function starterPicks(User $viewer, int $count = 24): array
    {
        $owned = array_flip(DB::table('franchise_lists')->where('user_id', $viewer->id)->pluck('franchise_id')->all());
        $popular = array_diff_key($this->popular(200), $owned);
        $features = $this->features(array_keys($popular));
        $frequency = array_count_values(array_merge(...array_map(fn (array $feature) => $feature['genres'], array_values($features)) ?: [[]]));

        $chosen = [];
        $perGenre = [];
        foreach (array_keys($popular) as $id) {
            $genres = $features[$id]['genres'] ?? [];
            // O gênero menos comum define a "cara" do anime; dois por gênero no máximo.
            usort($genres, fn (int $a, int $b) => ($frequency[$a] ?? 0) <=> ($frequency[$b] ?? 0));
            $primary = $genres[0] ?? 0;
            if (($perGenre[$primary] ?? 0) >= 2) {
                continue;
            }
            $perGenre[$primary] = ($perGenre[$primary] ?? 0) + 1;
            $chosen[] = $id;
            if (count($chosen) >= $count) {
                break;
            }
        }

        return $this->franchises->summaries($chosen, $viewer);
    }

    /**
     * Franquias da pessoa com nota alta, da mais bem avaliada (e mais recente) para baixo.
     *
     * @return array<int, float>
     */
    private function liked(User $viewer): array
    {
        return FranchiseList::query()->where('user_id', $viewer->id)->withAvg('seasons', 'score')
            ->orderByDesc('updated_at')->get()
            ->mapWithKeys(fn (FranchiseList $list) => [$list->franchise_id => (float) $list->effectiveScore()])
            ->filter(fn (float $score) => $score >= self::LIKED)
            ->sortDesc()->all();
    }

    /**
     * Quantas pessoas que o leitor segue têm cada franquia, contando só o que ele pode ver.
     *
     * @return array<int, int>
     */
    private function followed(User $viewer): array
    {
        if (! DB::table('follows')->where('follower_id', $viewer->id)->exists()) {
            return [];
        }

        return FranchiseList::visibleTo($viewer)
            ->whereIn('franchise_lists.user_id', DB::table('follows')->where('follower_id', $viewer->id)->select('following_id'))
            ->whereNotIn('franchise_lists.user_id', $viewer->blockedUserIds())
            ->groupBy('franchise_lists.franchise_id')
            ->selectRaw('franchise_lists.franchise_id, COUNT(DISTINCT franchise_lists.user_id) AS people')
            ->pluck('people', 'franchise_id')->map(fn ($count) => (int) $count)->all();
    }

    /**
     * Entradas públicas, de perfis públicos e contas ativas, criadas nos últimos dias.
     *
     * @return array<int, int>
     */
    private function recentActivity(): array
    {
        return Cache::remember('discover:trending:'.config('services.anime.provider'), self::SHARED_TTL, fn () => DB::table('franchise_lists')
            ->join('users', 'users.id', '=', 'franchise_lists.user_id')
            ->join('franchises', 'franchises.id', '=', 'franchise_lists.franchise_id')
            ->where('franchise_lists.visibility', 'public')->where('users.visibility', 'public')
            ->whereNull('users.suspended_at')->where('franchises.listed', true)
            ->where('franchises.source', config('services.anime.provider'))
            ->where('franchise_lists.created_at', '>=', now()->subDays(self::TRENDING_DAYS))
            ->groupBy('franchise_lists.franchise_id')->orderByRaw('COUNT(*) DESC')->limit(100)
            ->selectRaw('franchise_lists.franchise_id, COUNT(*) AS additions')
            ->pluck('additions', 'franchise_id')->map(fn ($count) => (int) $count)->all());
    }

    /**
     * As franquias mais populares do catálogo, com a maior popularidade entre as temporadas.
     *
     * @return array<int, int>
     */
    private function popular(int $limit): array
    {
        return Cache::remember('discover:popular:'.config('services.anime.provider').':'.$limit, self::SHARED_TTL, fn () => $this->popularityQuery()
            ->orderByRaw('MAX(animes.popularity) DESC')->limit($limit)
            ->pluck('popularity', 'franchise_id')->map(fn ($value) => (int) $value)->all());
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function popularityOf(array $ids): array
    {
        return $ids === [] ? [] : $this->popularityQuery()->whereIn('animes.franchise_id', $ids)
            ->pluck('popularity', 'franchise_id')->map(fn ($value) => (int) $value)->all();
    }

    private function popularityQuery()
    {
        return DB::table('animes')->join('franchises', 'franchises.id', '=', 'animes.franchise_id')
            ->where('franchises.listed', true)->where('franchises.source', config('services.anime.provider'))
            ->groupBy('animes.franchise_id')
            ->selectRaw('animes.franchise_id, COALESCE(MAX(animes.popularity), 0) AS popularity');
    }

    /**
     * Franquias com temporada na estação atual, com a popularidade dessa temporada.
     *
     * @return array<int, int>
     */
    private function seasonal(): array
    {
        [$season, $year] = self::currentSeason(now());

        return Cache::remember("discover:season:{$season}:{$year}:".config('services.anime.provider'), self::SHARED_TTL, fn () => $this->popularityQuery()
            ->where('animes.season', $season)->where('animes.season_year', $year)
            ->orderByRaw('MAX(animes.popularity) DESC')->limit(60)
            ->pluck('popularity', 'franchise_id')->map(fn ($value) => (int) $value)->all());
    }

    /** @return array{0: string, 1: int} */
    public static function currentSeason(Carbon $date): array
    {
        return [['WINTER', 'SPRING', 'SUMMER', 'FALL'][intdiv($date->month - 1, 3)], $date->year];
    }

    /**
     * Gêneros e estúdios principais de cada franquia.
     *
     * @param  list<int>  $ids
     * @return array<int, array{genres: list<int>, studios: list<int>}>
     */
    private function features(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }
        $features = array_fill_keys($ids, ['genres' => [], 'studios' => []]);
        foreach (array_chunk($ids, 1000) as $chunk) {
            DB::table('animes')->join('anime_genre', 'anime_genre.anime_id', '=', 'animes.id')
                ->whereIn('animes.franchise_id', $chunk)->distinct()
                ->get(['animes.franchise_id', 'anime_genre.genre_id'])
                ->each(function ($row) use (&$features) {
                    $features[$row->franchise_id]['genres'][] = (int) $row->genre_id;
                });
            DB::table('animes')->join('anime_studios', 'anime_studios.anime_id', '=', 'animes.id')
                ->whereIn('animes.franchise_id', $chunk)->where('anime_studios.is_main', true)->distinct()
                ->get(['animes.franchise_id', 'anime_studios.studio_id'])
                ->each(function ($row) use (&$features) {
                    $features[$row->franchise_id]['studios'][] = (int) $row->studio_id;
                });
        }

        return $features;
    }

    /**
     * Peso de cada gênero e estúdio no gosto da pessoa (0 a 1), pelas notas altas.
     *
     * @param  array<int, float>  $liked
     * @param  array<int, array{genres: list<int>, studios: list<int>}>  $features
     * @return array{genres: array<int, float>, studios: array<int, float>}
     */
    private function taste(array $liked, array $features): array
    {
        $taste = ['genres' => [], 'studios' => []];
        foreach ($liked as $franchise => $score) {
            $weight = ($score - self::LIKED + 1) / (10 - self::LIKED + 1);
            foreach (['genres', 'studios'] as $kind) {
                foreach ($features[$franchise][$kind] ?? [] as $id) {
                    $taste[$kind][$id] = ($taste[$kind][$id] ?? 0) + $weight;
                }
            }
        }
        foreach (['genres', 'studios'] as $kind) {
            $max = max([0, ...array_values($taste[$kind])]);
            $taste[$kind] = $max > 0 ? array_map(fn (float $value) => $value / $max, $taste[$kind]) : [];
        }

        return $taste;
    }

    /**
     * @return array<int, array{score: float, reason: array<string, mixed>}>
     */
    private function score(array $candidates, array $features, array $taste, array $followed, array $recent, array $popularity, User $viewer): array
    {
        $maxPopularity = log(1 + max([1, ...array_values($popularity)]));
        $maxRecent = log(1 + max([1, ...array_values($recent)]));
        $maxFollowed = log(1 + max([1, ...array_values($followed)]));
        $hasTaste = $taste['genres'] !== [];
        // Pouca gente seguida ou pouca atividade: o peso vai para a popularidade.
        $socialWeight = 0.2 * min(1, DB::table('follows')->where('follower_id', $viewer->id)->count() / 10);
        $trendWeight = 0.1 * min(1, array_sum($recent) / 50);
        $tasteWeight = $hasTaste ? 0.5 : 0.0;
        $popularityWeight = 1 - $socialWeight - $trendWeight - $tasteWeight;

        $scored = [];
        foreach (array_keys($candidates) as $id) {
            $genres = $features[$id]['genres'] ?? [];
            $genreScores = array_map(fn (int $genre) => $taste['genres'][$genre] ?? 0, $genres);
            $affinity = $genres === [] ? 0 : array_sum($genreScores) / sqrt(count($genres)) / 2;
            $studio = max([0, ...array_map(fn (int $studio) => $taste['studios'][$studio] ?? 0, $features[$id]['studios'] ?? [])]);
            $social = log(1 + ($followed[$id] ?? 0)) / $maxFollowed;
            $trend = log(1 + ($recent[$id] ?? 0)) / $maxRecent;
            $pop = log(1 + ($popularity[$id] ?? 0)) / $maxPopularity;

            $tasteScore = min(1, $affinity) * 0.8 + $studio * 0.2;
            $scored[$id] = [
                'score' => $tasteWeight * $tasteScore + $socialWeight * $social + $trendWeight * $trend + $popularityWeight * $pop,
                'reason' => match (true) {
                    ($followed[$id] ?? 0) > 0 => ['type' => 'followed', 'count' => $followed[$id]],
                    $hasTaste && $genreScores !== [] && max($genreScores) >= 0.5 => ['type' => 'genre', 'genre_id' => $genres[array_search(max($genreScores), $genreScores, true)]],
                    ($recent[$id] ?? 0) > 0 => ['type' => 'trending', 'count' => $recent[$id]],
                    default => ['type' => 'popular'],
                },
            ];
        }
        uasort($scored, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return $scored;
    }

    /**
     * Candidatos parecidos com uma franquia: gêneros em comum, mesmo estúdio e popularidade.
     *
     * @return array<int, array{score: float, reason: array<string, mixed>}>
     */
    private function similarTo(int $source, array $candidates, array $features, array $popularity): array
    {
        $genres = $features[$source]['genres'];
        $studios = $features[$source]['studios'];
        $maxPopularity = log(1 + max([1, ...array_values($popularity)]));
        $scored = [];
        foreach (array_keys($candidates) as $id) {
            $theirs = $features[$id]['genres'] ?? [];
            $union = count(array_unique([...$genres, ...$theirs]));
            $jaccard = $union === 0 ? 0 : count(array_intersect($genres, $theirs)) / $union;
            if ($jaccard < 0.34) {
                continue;
            }
            $sameStudio = array_intersect($studios, $features[$id]['studios'] ?? []) !== [];
            $scored[$id] = [
                'score' => $jaccard * 0.6 + ($sameStudio ? 0.2 : 0) + 0.2 * log(1 + ($popularity[$id] ?? 0)) / $maxPopularity,
                'reason' => ['type' => 'similar', 'source_id' => $source],
            ];
        }
        uasort($scored, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return $scored;
    }

    /**
     * Os melhores itens, sem repetir franquias entre seções e com no máximo PER_GENRE itens
     * do mesmo gênero principal.
     *
     * @param  array<int, array{reason: array<string, mixed>}>  $ranked
     * @param  array<int, true>  $used
     * @return list<array{id: int, reason: array<string, mixed>}>
     */
    private function pick(array $ranked, array $features, array $taste, array &$used): array
    {
        $picked = [];
        $perGenre = [];
        foreach ($ranked as $id => $entry) {
            if (isset($used[$id])) {
                continue;
            }
            $genres = $features[$id]['genres'] ?? [];
            usort($genres, fn (int $a, int $b) => ($taste['genres'][$b] ?? 0) <=> ($taste['genres'][$a] ?? 0) ?: $a <=> $b);
            $primary = $genres[0] ?? 0;
            if (($perGenre[$primary] ?? 0) >= self::PER_GENRE) {
                continue;
            }
            $perGenre[$primary] = ($perGenre[$primary] ?? 0) + 1;
            $used[$id] = true;
            $picked[] = ['id' => $id, 'reason' => $entry['reason']];
            if (count($picked) >= self::SECTION_SIZE) {
                break;
            }
        }

        return $picked;
    }

    /**
     * Troca ids por cartões do catálogo e nomes (gênero do motivo, franquia de origem).
     */
    private function present(array $sections, User $viewer): array
    {
        $ids = [];
        foreach ($sections as $section) {
            $ids = [...$ids, ...array_column($section['items'], 'id'), ...(isset($section['source_id']) ? [$section['source_id']] : [])];
        }
        $cards = collect($this->franchises->summaries(array_values(array_unique($ids)), $viewer))->keyBy('id');
        $genreIds = [];
        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                if (isset($item['reason']['genre_id'])) {
                    $genreIds[] = $item['reason']['genre_id'];
                }
            }
        }
        $genres = $genreIds === [] ? collect() : DB::table('genres')->whereIn('id', array_unique($genreIds))->pluck('name', 'id');

        return array_values(array_filter(array_map(function (array $section) use ($cards, $genres) {
            $items = [];
            foreach ($section['items'] as $item) {
                if (! $cards->has($item['id'])) {
                    continue;
                }
                $reason = $item['reason'];
                if (isset($reason['genre_id'])) {
                    $reason['genre'] = $genres[$reason['genre_id']] ?? null;
                    unset($reason['genre_id']);
                }
                unset($reason['source_id']);
                $items[] = ['franchise' => $cards[$item['id']], 'reason' => $reason];
            }
            $source = isset($section['source_id']) ? $cards->get($section['source_id']) : null;

            return [
                'key' => $section['key'],
                ...($source ? ['source' => ['id' => $source['id'], 'title' => $source['title'], 'title_english' => $source['title_english'] ?? null]] : []),
                'items' => $items,
            ];
        }, $sections), fn (array $section) => $section['items'] !== []));
    }
}
