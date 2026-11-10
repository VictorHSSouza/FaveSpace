<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AnimeListStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnimeListStatusController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('anime.view'), 403);

        return response()->json(['data' => AnimeListStatus::query()->orderBy('id')->get(['id', 'status'])]);
    }
}
