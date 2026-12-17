<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Recap;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A retrospectiva do ano, e o resumo de uma semana, de quem está logado. */
class RecapController extends Controller
{
    public function show(Request $request, Recap $recap, int $year): JsonResponse
    {
        abort_unless($year >= 2000 && $year <= now()->year, 404);

        return response()->json(['data' => $recap->for($request->user(), $year)]);
    }

    /** Anos em que a pessoa começou ou concluiu algum anime, do mais novo ao mais velho. */
    public function years(Request $request, Recap $recap): JsonResponse
    {
        return response()->json(['data' => $recap->years($request->user())]);
    }

    /** `date` é a segunda-feira que abre a semana, que já precisa ter começado. */
    public function week(Request $request, Recap $recap, string $date): JsonResponse
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        abort_unless($start && $start->format('Y-m-d') === $date && $start->isMonday() && $start->year >= 2000 && $start->isPast(), 404);

        return response()->json(['data' => $recap->week($request->user(), $start)]);
    }
}
