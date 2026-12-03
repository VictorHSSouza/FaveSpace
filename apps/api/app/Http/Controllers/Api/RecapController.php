<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Recap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A retrospectiva do ano de quem está logado. */
class RecapController extends Controller
{
    public function show(Request $request, Recap $recap, int $year): JsonResponse
    {
        abort_unless($year >= 2000 && $year <= now()->year, 404);

        return response()->json(['data' => $recap->for($request->user(), $year)]);
    }
}
