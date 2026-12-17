<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use App\Models\User;
use App\Services\Avatars;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Temporada atual entre amigos": os animes da temporada que quem eu sigo está vendo ou
 * terminou, com quantas pessoas e a nota média entre elas. Se a temporada ainda não tem
 * ninguém, mostra o que essas pessoas estão assistindo agora, de qualquer temporada.
 */
class SeasonFriendsController extends Controller
{
    private const LIMIT = 12;

    private const PEOPLE = 5;

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'season' => ['sometimes', 'in:WINTER,SPRING,SUMMER,FALL'],
            'year' => ['sometimes', 'integer', 'between:1900,2100', 'required_with:season'],
        ]);
        $viewer = $request->user();
        [$season, $year] = isset($data['season']) ? [$data['season'], (int) $data['year']] : self::seasonOf(now());
        $statuses = AnimeListStatus::whereIn('status', ['Watching', 'Completed'])->pluck('id', 'status');

        $mode = 'season';
        $rows = $this->aggregate($this->entries($viewer, $statuses->values()->all())
            ->where('animes.season', $season)->where('animes.season_year', $year));
        if ($rows->isEmpty() && ! isset($data['season']) && $statuses->has('Watching')) {
            $mode = 'watching';
            $rows = $this->aggregate($this->entries($viewer, [$statuses['Watching']]));
        }

        $ids = $rows->pluck('anime_id')->all();
        $animes = Anime::with('images')->whereKey($ids)->get()->keyBy('id');
        $people = $this->entries($viewer, $mode === 'watching' ? [$statuses['Watching']] : $statuses->values()->all())
            ->whereIn('anime_lists.anime_id', $ids)
            ->join('users', 'users.id', '=', 'franchise_lists.user_id')
            ->orderByDesc('anime_lists.updated_at')
            ->get(['anime_lists.anime_id', 'users.id', 'users.name', 'users.username', 'users.avatar'])
            ->groupBy('anime_id');

        return response()->json(['data' => [
            'mode' => $mode,
            'season' => $season,
            'year' => $year,
            'items' => $rows->map(function ($row) use ($animes, $people) {
                $anime = $animes->get($row->anime_id);

                return [
                    'anime' => [
                        'id' => $anime->id, 'franchise_id' => $anime->franchise_id,
                        'title' => $anime->title, 'title_english' => $anime->title_english,
                        'image' => $anime->coverImageUrl(), 'season' => $anime->season, 'season_year' => $anime->season_year,
                    ],
                    'people_count' => (int) $row->people_count,
                    'average_score' => $row->average_score !== null ? round((float) $row->average_score, 1) : null,
                    'people' => ($people->get($row->anime_id) ?? collect())->unique('id')->take(self::PEOPLE)
                        ->map(fn ($person) => ['id' => (int) $person->id, 'name' => $person->name, 'username' => $person->username, 'avatar' => Avatars::url($person->avatar)])
                        ->values()->all(),
                ];
            })->values()->all(),
        ]]);
    }

    /** WINTER = jan–mar, SPRING = abr–jun, SUMMER = jul–set, FALL = out–dez (como no AniList). */
    public static function seasonOf(CarbonInterface $date): array
    {
        return [['WINTER', 'SPRING', 'SUMMER', 'FALL'][intdiv($date->month - 1, 3)], $date->year];
    }

    /**
     * Temporadas em listas de quem o leitor segue e que ele pode ver, com um dos status.
     * A temporada sem status ou nota próprios herda os da franquia.
     *
     * @param  list<int>  $statuses
     */
    private function entries(User $viewer, array $statuses): Builder
    {
        $following = DB::table('follows')->where('follower_id', $viewer->id)->select('following_id');
        $visible = FranchiseList::visibleTo($viewer)->whereIn('franchise_lists.user_id', $following)->select('franchise_lists.id');

        return DB::table('anime_lists')
            ->join('franchise_lists', 'franchise_lists.id', '=', 'anime_lists.franchise_list_id')
            ->join('animes', 'animes.id', '=', 'anime_lists.anime_id')
            ->whereIn('anime_lists.franchise_list_id', $visible)
            ->whereIn(DB::raw('COALESCE(anime_lists.status_id, franchise_lists.status_id)'), $statuses)
            ->where(fn (Builder $animes) => $animes->where('animes.is_adult', false)->orWhereNull('animes.is_adult'));
    }

    /** Um anime por linha: mais gente primeiro, depois a maior nota média. */
    private function aggregate(Builder $entries)
    {
        return $entries->groupBy('anime_lists.anime_id')
            ->selectRaw('anime_lists.anime_id AS anime_id, COUNT(DISTINCT franchise_lists.user_id) AS people_count, AVG(COALESCE(anime_lists.score, franchise_lists.score)) AS average_score')
            ->orderByDesc('people_count')->orderByRaw('AVG(COALESCE(anime_lists.score, franchise_lists.score)) IS NULL')->orderByDesc('average_score')->orderBy('anime_lists.anime_id')
            ->limit(self::LIMIT)->get();
    }
}
