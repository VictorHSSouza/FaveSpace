<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ContentVisibility;
use App\Services\TierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TierController extends Controller
{
    public function show(Request $request, string $category): JsonResponse
    {
        return DB::transaction(function () use ($request, $category) {
            ContentVisibility::lockOwner($request->user()->id);

            return response()->json(['data' => TierService::ensure($request->user()->id, $category)->load('tiers')]);
        });
    }

    public function update(Request $request, string $category): JsonResponse
    {
        $data = $request->validate(['expected_revision' => ['required', 'integer', 'min:1'], 'tiers' => ['required', 'array', 'min:1', 'max:30'], 'tiers.*.id' => ['sometimes', 'integer', 'min:1'], 'tiers.*.name' => ['required', 'string', 'max:50', 'distinct'], 'tiers.*.minimum_score' => ['required', 'numeric', 'min:0', 'max:10', 'decimal:0,1']]);

        return response()->json(['data' => TierService::replace($request->user(), $category, $data)]);
    }

    public function position(Request $request, string $category, int $entry): JsonResponse
    {
        $data = $request->validate(['expected_revision' => ['required', 'integer', 'min:1'], 'before_id' => ['present', 'nullable', 'integer', 'min:1']]);

        return response()->json(['data' => TierService::position($request->user(), $category, $entry, $data)]);
    }
}
