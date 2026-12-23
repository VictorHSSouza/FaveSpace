<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveCharacterListRequest;
use App\Http\Resources\CharacterListResource;
use App\Models\CharacterList;
use App\Models\CharacterListReview;
use App\Models\User;
use App\Services\CharacterListService;
use App\Services\ContentVisibility;
use App\Services\QueryFilters;
use App\Services\ReviewVersionService;
use App\Services\TierService;
use App\Visibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CharacterListController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->collection($request, $request->user());
    }

    public function publicIndex(Request $request, User $user): AnonymousResourceCollection
    {
        return $this->collection($request, $user);
    }

    private function collection(Request $request, User $owner): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('character.view'), 403);
        $f = $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:255'], 'score_min' => ['sometimes', 'numeric', 'min:0', 'max:10'], 'score_max' => ['sometimes', 'numeric', 'min:0', 'max:10'], 'tier_id' => ['sometimes', 'integer', 'min:1'], 'visibility' => ['sometimes', Rule::enum(Visibility::class)], 'franchise_id' => ['sometimes', 'integer', 'min:1'], 'character_id' => ['sometimes', 'integer', 'min:1'], 'sort' => ['sometimes', 'in:name,score,tier,created_at,updated_at'], 'order' => ['sometimes', 'in:asc,desc'], 'page' => ['sometimes', 'integer', 'min:1']]);
        if (isset($f['score_min'],$f['score_max'])) {
            abort_if($f['score_min'] > $f['score_max'], 422, 'Invalid score range.');
        }
        $q = CharacterList::visibleTo($request->user())->where('user_id', $owner->id)->with(['tier', 'character' => fn ($characters) => $characters->withImage()->withOrigin()->withPublicFavoriteState($request->user()), 'reviewPublication', 'reviews' => fn ($reviews) => $reviews->current()->visibleTo($request->user())->withInteractionCounts($request->user())->withSavedState($request->user())]);
        if (! empty($f['q'])) {
            $q->whereHas('character', function ($characters) use ($f) {
                $characters->where(function ($names) use ($f) {
                    QueryFilters::text($names, ['characters.name', 'characters.name_kanji'], trim($f['q']));
                    $names->orWhereHas('visibleNicknames', function ($nicknames) use ($f) {
                        QueryFilters::text($nicknames, ['character_nicknames.nickname'], trim($f['q']));
                    });
                });
            });
        }
        foreach (['tier_id', 'visibility', 'character_id'] as $field) {
            if (isset($f[$field])) {
                $q->where($field, $f[$field]);
            }
        }
        if (isset($f['franchise_id'])) {
            $q->whereHas('character.animes', fn ($animes) => $animes->forActiveProvider()->withoutHentai()->where('franchise_id', $f['franchise_id']));
        }
        QueryFilters::range($q, 'character_lists.score', $f, 'score');
        if (($f['sort'] ?? null) === 'tier') {
            TierService::sort($q, 'character_lists', $f);
        } else {
            QueryFilters::order($q, ['name' => '(SELECT characters.name FROM characters WHERE characters.id=character_lists.character_id)', 'score' => 'character_lists.score', 'created_at' => 'character_lists.created_at', 'updated_at' => 'character_lists.updated_at'], $f, 'updated_at', 'desc');
        }

        return CharacterListResource::collection($q->paginate(25)->withQueryString());
    }

    public function store(SaveCharacterListRequest $request): JsonResponse
    {
        return (new CharacterListResource(app(CharacterListService::class)->save($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function update(SaveCharacterListRequest $request, CharacterList $characterList): CharacterListResource
    {
        return new CharacterListResource(app(CharacterListService::class)->save($request->user(), $request->validated(), $characterList));
    }

    public function destroy(Request $request, CharacterList $characterList): JsonResponse
    {
        abort_unless($characterList->user_id === $request->user()->id, 403);
        DB::transaction(function () use ($characterList) {
            ContentVisibility::lockOwner($characterList->user_id);
            $characterList->delete();
        });

        return response()->json(['message' => 'Character entry deleted.']);
    }

    public function history(Request $request, CharacterList $characterList): JsonResponse
    {
        abort_unless(CharacterList::visibleTo($request->user())->whereKey($characterList->id)->exists(), 404);

        return response()->json($characterList->reviews()->visibleTo($request->user())->withInteractionCounts($request->user())->withSavedState($request->user())->orderByDesc('created_at')->orderByDesc('id')->paginate(25));
    }

    public function visibility(Request $request, CharacterList $characterList, CharacterListReview $review): JsonResponse
    {
        abort_unless($characterList->user_id === $request->user()->id, 403);
        abort_unless($review->character_list_id === $characterList->id, 404);
        $data = $request->validate(['visibility' => ['required', Rule::enum(Visibility::class)]]);

        return response()->json(['data' => app(ReviewVersionService::class)->setVisibility($characterList, $review, $data)]);
    }

    public function deleteReview(Request $request, CharacterList $characterList, CharacterListReview $review): JsonResponse
    {
        abort_unless($characterList->user_id === $request->user()->id, 403);
        abort_unless($review->character_list_id === $characterList->id, 404);
        app(ReviewVersionService::class)->delete($characterList, $review);

        return response()->json(['message' => 'Review deleted.']);
    }
}
