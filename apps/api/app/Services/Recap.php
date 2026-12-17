<?php

namespace App\Services;

use App\Models\ChallengeEntry;
use App\Models\Character;
use App\Models\FranchiseList;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A retrospectiva de um ano de uma pessoa: o que concluiu (a partir de completed_at), quanto
 * tempo isso deu, os gêneros e as notas mais altas, as resenhas, o #1 em cada desafio e como
 * ela se compara a quem segue. Fica em cache até a biblioteca mudar.
 */
class Recap
{
    /** Duração média de um episódio, em minutos, já que o catálogo não guarda a de cada anime. */
    public const MINUTES_PER_EPISODE = 24;

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, int $year): array
    {
        $version = implode(':', [
            DB::table('franchise_lists')->where('user_id', $user->id)->max('updated_at'),
            DB::table('franchise_lists')->where('user_id', $user->id)->count(),
            DB::table('character_lists')->where('user_id', $user->id)->max('updated_at'),
            DB::table('challenge_entries')->where('user_id', $user->id)->max('updated_at'),
            DB::table('follows')->where('follower_id', $user->id)->count(),
        ]);

        return Cache::remember("recap:{$user->id}:{$year}:".md5($version), now()->addHour(), fn () => $this->build($user, $year));
    }

    /**
     * Anos com algo para a retrospectiva contar: um anime ou temporada começado ou concluído.
     *
     * @return list<int>
     */
    public function years(User $user): array
    {
        $lists = FranchiseList::query()->available()->where('user_id', $user->id);
        $dates = (clone $lists)->pluck('completed_at')
            ->merge((clone $lists)->pluck('started_at'))
            ->merge(DB::table('anime_lists')->whereIn('franchise_list_id', (clone $lists)->select('id'))->pluck('completed_at'));

        return $dates->filter()
            ->map(fn ($date) => CarbonImmutable::parse($date)->year)
            ->filter(fn (int $year) => $year >= 2000 && $year <= now()->year)
            ->unique()->sortDesc()->values()->all();
    }

    /**
     * O resumo de uma semana (segunda a domingo): o que a pessoa concluiu, quanto tempo deu, as
     * resenhas, os seguidores novos e as conquistas. É curto e muda pouco, então não fica em cache.
     *
     * @return array{week_start: string, week_end: string, completed_count: int, episodes: int, hours: int, reviews_count: int, new_followers: int, achievements: list<array{key: string, name: string, icon: string}>, completed: list<array<string, mixed>>}
     */
    public function week(User $user, CarbonImmutable $start): array
    {
        $from = $start->startOfWeek();
        $to = $from->endOfWeek();
        $completed = FranchiseList::query()->available()->where('user_id', $user->id)
            ->whereBetween('completed_at', [$from, $to])
            ->with('franchise.representative.images')->withAvg('seasons', 'score')
            ->orderByDesc('completed_at')->orderByDesc('id')
            ->get();
        $episodes = $this->episodes($user, $from, $to);
        $achievements = DB::table('user_achievements')->where('user_id', $user->id)->whereBetween('earned_at', [$from, $to])
            ->orderBy('earned_at')->pluck('key')
            ->filter(fn (string $key) => isset(Achievements::CATALOG[$key]))
            ->map(fn (string $key) => ['key' => $key, 'name' => Achievements::CATALOG[$key]['name'], 'icon' => Achievements::CATALOG[$key]['icon']])
            ->values()->all();

        return [
            'week_start' => $from->toDateString(),
            'week_end' => $to->toDateString(),
            'completed_count' => $completed->count(),
            'episodes' => $episodes,
            'hours' => (int) round($episodes * self::MINUTES_PER_EPISODE / 60),
            'reviews_count' => $this->reviews($user, $from, $to),
            'new_followers' => DB::table('follows')->where('following_id', $user->id)->whereBetween('follows.created_at', [$from, $to])
                ->whereIn('follower_id', User::query()->active()->select('id'))->count(),
            'achievements' => $achievements,
            'completed' => $completed->take(6)->map(fn (FranchiseList $list) => [
                'id' => $list->id,
                'franchise_id' => $list->franchise_id,
                'title' => $list->franchise->title,
                'title_english' => $list->franchise->title_english,
                'image' => $list->franchise->representative?->coverImageUrl(),
                'score' => $list->effectiveScore(),
            ])->values()->all(),
        ];
    }

    /** Se a semana teve algo para contar: só então o resumo vira aviso. */
    public static function eventful(array $week): bool
    {
        return $week['completed_count'] + $week['episodes'] + $week['reviews_count'] + $week['new_followers'] + count($week['achievements']) > 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function build(User $user, int $year): array
    {
        $from = CarbonImmutable::create($year)->startOfYear();
        $to = $from->endOfYear();

        $completed = FranchiseList::query()->available()->where('user_id', $user->id)
            ->whereBetween('completed_at', [$from, $to])
            ->with('franchise.representative.images')->withAvg('seasons', 'score')
            ->get();
        $months = array_fill(0, 12, 0);
        foreach ($completed as $list) {
            $months[$list->completed_at->month - 1]++;
        }

        $seasons = $this->seasons($user, $from, $to);
        $episodes = (int) (clone $seasons)->sum('animes.episodes');
        $genres = (clone $seasons)
            ->join('anime_genre', 'anime_genre.anime_id', '=', 'animes.id')
            ->join('genres', 'genres.id', '=', 'anime_genre.genre_id')
            ->whereRaw('LOWER(genres.name) <> ?', ['hentai'])
            ->groupBy('genres.name')
            ->selectRaw('genres.name AS name, COUNT(DISTINCT animes.franchise_id) AS total')
            ->orderByDesc('total')->orderBy('genres.name')->limit(3)->get()
            ->map(fn ($genre) => ['name' => $genre->name, 'count' => (int) $genre->total])->all();

        $ranked = $completed
            ->map(fn (FranchiseList $list) => ['list' => $list, 'score' => $list->effectiveScore()])
            ->filter(fn (array $row) => $row['score'] !== null)
            ->sortBy([['score', 'desc'], [fn (array $row) => $row['list']->completed_at->getTimestamp(), 'desc']])
            ->take(5)->values();

        return [
            'year' => $year,
            'completed_count' => $completed->count(),
            'started_count' => FranchiseList::query()->available()->where('user_id', $user->id)->whereBetween('started_at', [$from, $to])->count(),
            'episodes' => $episodes,
            'hours' => (int) round($episodes * self::MINUTES_PER_EPISODE / 60),
            'months' => $months,
            'top_genres' => $genres,
            'top_animes' => $ranked->map(fn (array $row) => [
                'id' => $row['list']->id,
                'franchise_id' => $row['list']->franchise_id,
                'title' => $row['list']->franchise->title,
                'title_english' => $row['list']->franchise->title_english,
                'image' => $row['list']->franchise->representative?->coverImageUrl(),
                'score' => $row['score'],
            ])->all(),
            'top_character' => $this->topCharacter($user, $from, $to),
            'reviews_count' => $this->reviews($user, $from, $to),
            'challenges' => $this->challenges($user, $from, $to),
            'following' => $this->following($user, $from, $to, $completed->count()),
        ];
    }

    private function topCharacter(User $user, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $row = DB::table('character_lists')->where('user_id', $user->id)->whereNotNull('score')
            ->whereBetween('updated_at', [$from, $to])
            ->orderByDesc('score')->orderByDesc('updated_at')->first(['character_id', 'score']);
        $character = $row ? Character::query()->withImage()->withOrigin()->find($row->character_id) : null;

        return $character ? [
            'id' => $character->id, 'name' => $character->name, 'image' => $character->image,
            'origin_title' => $character->origin_title, 'origin_title_english' => $character->origin_title_english,
            'score' => round((float) $row->score, 1),
        ] : null;
    }

    /** Temporadas concluídas no período, sem as adultas. */
    private function seasons(User $user, CarbonImmutable $from, CarbonImmutable $to): QueryBuilder
    {
        return DB::table('anime_lists')
            ->join('franchise_lists', 'franchise_lists.id', '=', 'anime_lists.franchise_list_id')
            ->join('animes', 'animes.id', '=', 'anime_lists.anime_id')
            ->where('franchise_lists.user_id', $user->id)
            ->whereBetween('anime_lists.completed_at', [$from, $to])
            ->where(fn ($animes) => $animes->where('animes.is_adult', false)->orWhereNull('animes.is_adult'));
    }

    private function episodes(User $user, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $this->seasons($user, $from, $to)->sum('animes.episodes');
    }

    private function reviews(User $user, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $lists = DB::table('franchise_lists')->where('user_id', $user->id)->select('id');

        return DB::table('review_publications')
            ->whereBetween('created_at', [$from, $to])
            // Cada temporada tem a sua publicação desde o começo, vazia até ganhar texto.
            ->where(fn ($written) => $written
                ->whereExists(fn ($reviews) => $reviews->selectRaw('1')->from('franchise_list_reviews')->whereColumn('franchise_list_reviews.review_publication_id', 'review_publications.id'))
                ->orWhereExists(fn ($reviews) => $reviews->selectRaw('1')->from('anime_list_reviews')->whereColumn('anime_list_reviews.review_publication_id', 'review_publications.id'))
                ->orWhereExists(fn ($reviews) => $reviews->selectRaw('1')->from('character_list_reviews')->whereColumn('character_list_reviews.review_publication_id', 'review_publications.id')))
            ->where(fn ($publications) => $publications
                ->whereIn('franchise_list_id', $lists)
                ->orWhereIn('anime_list_id', DB::table('anime_lists')->whereIn('franchise_list_id', $lists)->select('id'))
                ->orWhereIn('character_list_id', DB::table('character_lists')->where('user_id', $user->id)->select('id')))
            ->count();
    }

    /** O #1 de cada desafio em que a pessoa votou ou mexeu no ano. */
    private function challenges(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return ChallengeEntry::query()->where('user_id', $user->id)
            ->whereBetween('updated_at', [$from, $to])
            ->whereHas('challenge', fn ($challenges) => $challenges->published())
            ->with(['challenge', 'picks' => fn ($picks) => $picks->where('position', 1), 'picks.characters' => fn ($characters) => $characters->withImage()])
            ->orderByDesc('updated_at')->limit(6)->get()
            ->filter(fn (ChallengeEntry $entry) => $entry->picks->isNotEmpty())
            ->map(fn (ChallengeEntry $entry) => [
                'challenge' => ['slug' => $entry->challenge->slug, 'title' => $entry->challenge->title],
                'characters' => $entry->picks->first()->characters
                    ->map(fn (Character $character) => ['id' => $character->id, 'name' => $character->name, 'image' => $character->image])->values()->all(),
            ])->values()->all();
    }

    /**
     * Em quantos % de quem a pessoa segue ela concluiu mais animes no ano. Só conta o que
     * cada um deixa ela ver.
     */
    private function following(User $user, CarbonImmutable $from, CarbonImmutable $to, int $mine): ?array
    {
        $following = User::query()->active()
            ->whereIn('id', DB::table('follows')->where('follower_id', $user->id)->select('following_id'))
            ->pluck('id');
        if ($following->isEmpty()) {
            return null;
        }
        $counts = FranchiseList::visibleTo($user)->whereIn('franchise_lists.user_id', $following)
            ->whereBetween('franchise_lists.completed_at', [$from, $to])
            ->groupBy('franchise_lists.user_id')
            ->selectRaw('franchise_lists.user_id AS user_id, COUNT(*) AS total')
            ->pluck('total', 'user_id');
        $below = $following->filter(fn (int $id) => (int) ($counts[$id] ?? 0) < $mine)->count();

        return [
            'count' => $following->count(),
            'percent_above' => (int) round(100 * $below / $following->count()),
            'average' => round($following->sum(fn (int $id) => (int) ($counts[$id] ?? 0)) / $following->count(), 1),
        ];
    }
}
