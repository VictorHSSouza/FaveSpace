<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Anime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Estreias da semana para a coluna do feed: os animes que estreiam de hoje até daqui a seis dias,
 * os mais populares primeiro e mostrados em ordem de data. Sem nenhuma, as próximas estreias dos
 * sessenta dias seguintes (`mode: upcoming`).
 *
 * Só conta data de dia certo: o catálogo grava "2027" como 2027-01-01, então vale
 * `start_date_precision = day` ou, nos animes importados antes dessa coluna, uma data que não cai
 * no dia 1º.
 */
class PremiereController extends Controller
{
    private const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('anime.view'), 403);

        $today = now()->startOfDay();
        $mode = 'week';
        $animes = $this->between($today->toDateString(), $today->copy()->addDays(6)->toDateString());
        if ($animes->isEmpty()) {
            $mode = 'upcoming';
            $animes = $this->between($today->copy()->addDays(7)->toDateString(), $today->copy()->addDays(60)->toDateString());
        }

        return response()->json(['data' => [
            'mode' => $mode,
            'items' => $animes->sortBy(fn (Anime $anime) => [$anime->start_date->toDateString(), $anime->id])->values()
                ->map(fn (Anime $anime) => [
                    'id' => $anime->id,
                    'franchise_id' => $anime->franchise_id,
                    'title' => $anime->title,
                    'title_english' => $anime->title_english,
                    'type' => $anime->type,
                    'start_date' => $anime->start_date->toDateString(),
                    'image' => $anime->coverImageUrl(),
                ])->all(),
        ]]);
    }

    /** @return Collection<int, Anime> */
    private function between(string $from, string $to)
    {
        return Anime::query()->forActiveProvider()->withoutHentai()->with('images')
            ->whereNotNull('franchise_id')
            ->whereDate('start_date', '>=', $from)->whereDate('start_date', '<=', $to)
            ->where(fn (Builder $exact) => $exact->where('start_date_precision', 'day')
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('start_date_precision')->whereRaw('CAST(SUBSTR(CAST(animes.start_date AS TEXT), 9, 2) AS INTEGER) <> 1')))
            ->orderByRaw('animes.popularity IS NULL ASC')->orderByDesc('popularity')->orderBy('animes.id')
            ->limit(self::LIMIT)->get();
    }
}
