<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchFranchiseRequest;
use App\Http\Resources\FranchiseResource;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Services\CatalogSearch;
use App\Services\FranchiseService;
use Illuminate\Http\Request;

class FranchiseController extends Controller
{
    private function summaryRelations(): array
    {
        return [
            'representative.images',
            'animes' => fn ($query) => $query->without('approvedDescriptions')
                ->select(['id', 'franchise_id', 'source', 'score', 'episodes', 'popularity', 'start_date', 'end_date', 'season_year', 'is_adult']),
        ];
    }

    public function __construct(private FranchiseService $franchiseService) {}

    public function index(SearchFranchiseRequest $request)
    {
        abort_unless($request->user()->can('anime.view'), 403);
        $franchises = CatalogSearch::franchise($request->filters())
            ->withPublicFavoriteState($request->user())->with($this->summaryRelations())
            ->paginate(25)->withQueryString();
        // A marca gravada percorre o catálogo; os itens da página são conferidos ao vivo.
        $visible = Franchise::query()->withoutHentai()->whereKey($franchises->getCollection()->modelKeys())->pluck('id')->all();
        $franchises->setCollection($franchises->getCollection()->filter(fn (Franchise $franchise) => in_array($franchise->id, $visible, true))->values());
        $this->franchiseService->loadCatalogLabels($franchises->getCollection()->flatMap->animes);
        $franchises->setCollection($franchises->getCollection()->map(
            fn (Franchise $franchise) => $this->franchiseService->details($franchise, withSeasons: false, withStaff: false)
        ));

        return FranchiseResource::collection($franchises);
    }

    public function show(Request $request, int $franchise)
    {
        if (! $request->user()->can('anime.view')) {
            return response()->json([
                'message' => 'You are not authorized to view animes.',
            ], 403);
        }

        $model = $this->franchiseService->resolve($franchise);

        if (! $model) {
            abort(404);
        }

        $model->loadPublicFavoriteState($request->user());

        $details = $this->franchiseService->details($model, withSeasons: true, withStaff: true);
        // A página do catálogo leva quem já tem a franquia para a própria biblioteca.
        $details['viewer_list_id'] = FranchiseList::query()
            ->where('user_id', $request->user()->id)
            ->where('franchise_id', $model->id)
            ->value('id');
        $details['related_franchises'] = $this->franchiseService->relatedFranchises($model);

        return new FranchiseResource($details);
    }

    public function search(SearchFranchiseRequest $request)
    {
        return $this->index($request);
    }
}
