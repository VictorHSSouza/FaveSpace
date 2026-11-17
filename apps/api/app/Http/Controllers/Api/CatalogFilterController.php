<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FilterOptionRequest;
use App\Models\FranchiseList;
use App\Services\FilterOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogFilterController extends Controller
{
    public function anime(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('anime.view'), 403);

        return response()->json(['data' => FilterOptions::catalog()]);
    }

    public function franchises(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('anime.view'), 403);

        return response()->json(['data' => FilterOptions::catalog(true)]);
    }

    public function characters(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('character.view'), 403);

        return response()->json(['data' => FilterOptions::characters()]);
    }

    public function lists(): JsonResponse
    {
        $this->authorize('viewAny', FranchiseList::class);

        return response()->json(['data' => FilterOptions::libraries()]);
    }

    public function related(FilterOptionRequest $request, string $kind): JsonResponse
    {
        abort_unless($request->user()->can('anime.view'), 403);
        $page = FilterOptions::related($kind, $request->filters())->paginate(25)->withQueryString();

        return response()->json([
            'data' => $page->items(),
            'links' => ['first' => $page->url(1), 'last' => $page->url($page->lastPage()), 'prev' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
            'meta' => ['current_page' => $page->currentPage(), 'from' => $page->firstItem(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'to' => $page->lastItem(), 'total' => $page->total()],
        ]);
    }
}
