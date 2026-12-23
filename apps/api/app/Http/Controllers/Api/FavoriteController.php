<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogFavoriteResource;
use App\Http\Resources\SavedTextResource;
use App\Models\Anime;
use App\Models\CatalogFavorite;
use App\Models\Character;
use App\Models\CharacterList;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\ReviewComment;
use App\Models\ReviewInteraction;
use App\Models\User;
use App\Notifications\ListFavorited;
use App\ReviewInteractionKind;
use App\Services\FavoriteShelf;
use App\Services\ProfilePrivacyService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FavoriteController extends Controller
{
    public function anime(Request $request, Anime $anime): JsonResponse
    {
        return $this->catalogAction($request, $anime);
    }

    public function franchise(Request $request, Franchise $franchise): JsonResponse
    {
        return $this->catalogAction($request, $franchise);
    }

    public function character(Request $request, Character $character): JsonResponse
    {
        return $this->catalogAction($request, $character);
    }

    public function franchiseList(Request $request, FranchiseList $franchiseList): JsonResponse
    {
        return $this->catalogAction($request, $franchiseList);
    }

    private function catalogAction(Request $request, Anime|Franchise|FranchiseList|Character $target): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer->can($target instanceof Character ? 'character.view' : 'anime.view'), 403);
        $available = match (true) {
            $target instanceof Anime => Anime::forActiveProvider()->withoutHentai()->whereKey($target->id)->exists(),
            $target instanceof Franchise => Franchise::forActiveProvider()->withoutHentai()->whereKey($target->id)->exists(),
            $target instanceof Character => Character::forActiveProvider()->withoutAdultOnly()->whereKey($target->id)->exists(),
            default => FranchiseList::visibleTo($viewer)->whereKey($target->id)->where('visibility', '<>', 'private')->exists(),
        };
        abort_unless($available, 404);
        $folderId = null;
        if (! $request->isMethod('DELETE')) {
            $data = $request->validate(['folder_id' => ['sometimes', 'nullable', 'integer', Rule::prohibitedIf(! ($target instanceof FranchiseList)), Rule::exists('favorite_folders', 'id')->where('user_id', $viewer->id)]]);
            $folderId = $data['folder_id'] ?? null;
        }
        $record = null;
        if ($request->isMethod('DELETE')) {
            $target->catalogFavorites()->where('user_id', $viewer->id)->delete();
        } else {
            $record = DB::transaction(function () use ($target, $viewer, $folderId): CatalogFavorite {
                if ($target instanceof Franchise) {
                    Franchise::whereKey($target->id)->lockForUpdate()->firstOrFail();
                }
                $record = $target->catalogFavorites()->firstOrCreate(['user_id' => $viewer->id], ['folder_id' => $folderId]);
                if ($record->wasRecentlyCreated && $target instanceof FranchiseList && $target->user_id !== $viewer->id) {
                    $target->user->notify(new ListFavorited($target->id, $viewer->id));
                }

                return $record;
            });
        }

        return response()->json(['data' => [
            'favorite_id' => $record?->id, 'viewer_favorited' => ! $request->isMethod('DELETE'),
            'favorites_count' => $target->catalogFavorites()->count(),
        ]]);
    }

    public function comment(Request $request, ReviewComment $comment): JsonResponse
    {
        abort_unless(ReviewComment::visibleTo($request->user())->whereKey($comment->id)->exists(), 404);
        if ($request->isMethod('DELETE')) {
            $comment->interactions()->where('user_id', $request->user()->id)->where('kind', ReviewInteractionKind::Favorite)->delete();
            $record = null;
        } else {
            $record = $comment->interactions()->firstOrCreate(['user_id' => $request->user()->id, 'kind' => ReviewInteractionKind::Favorite]);
        }

        return response()->json(['data' => ['kind' => 'favorite', 'favorite_id' => $record?->id, 'viewer_favorited' => ! $request->isMethod('DELETE')]]);
    }

    /**
     * Contadores, capas e audiência dos próprios favoritos, para a coleção automática "Favoritos".
     */
    public function summary(Request $request): JsonResponse
    {
        $viewer = $request->user();

        return response()->json(['data' => [
            ...FavoriteShelf::summary($viewer, $viewer),
            'visibility' => $viewer->favorites_visibility ?? 'private',
            'allowed_visibilities' => ProfilePrivacyService::allowedAudiences($viewer->visibility),
        ]]);
    }

    /** Os favoritos de outra pessoa, quando ela deixou o leitor ver. */
    public function userSummary(Request $request, int $user): JsonResponse
    {
        $owner = FavoriteShelf::ownerFor($request->user(), $user) ?? abort(404);

        return response()->json(['data' => [
            ...FavoriteShelf::summary($owner, $request->user()),
            'owner' => $owner->only(['id', 'name', 'username', 'avatar']),
        ]]);
    }

    public function userCatalog(Request $request, int $user): AnonymousResourceCollection
    {
        $data = $request->validate(['type' => ['required', 'string', Rule::in(['franchise', 'character'])]]);
        $viewer = $request->user();
        $owner = FavoriteShelf::ownerFor($viewer, $user) ?? abort(404);

        return CatalogFavoriteResource::collection($this->catalogPage(
            FavoriteShelf::items($owner, $viewer)->whereNotNull($data['type'].'_id'), $viewer,
        ));
    }

    public function texts(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['type' => ['sometimes', 'string', Rule::in(['review', 'franchise_review', 'anime_review', 'character_review', 'comment'])]]);
        $viewer = $request->user();
        $query = ReviewInteraction::where('user_id', $viewer->id)->where('kind', ReviewInteractionKind::Favorite)->visibleTo($viewer);
        if (($data['type'] ?? null) === 'review') {
            $query->whereNull('review_comment_id');
        } elseif (isset($data['type'])) {
            $column = ['franchise_review' => 'franchise_list_review_id', 'anime_review' => 'anime_list_review_id', 'character_review' => 'character_list_review_id', 'comment' => 'review_comment_id'][$data['type']];
            $query->whereNotNull($column);
        }
        $items = $query->with([
            'characterListReview' => fn ($reviews) => $reviews->visibleTo($viewer)->withInteractionCounts($viewer)
                ->with(['characterList.user', 'characterList.character' => fn ($characters) => $characters->withImage()]),
            'franchiseListReview' => fn ($reviews) => $reviews->visibleTo($viewer)->withInteractionCounts($viewer)
                ->with(['franchiseList' => fn ($lists) => $lists->withAvg('seasons', 'score')->with('user', 'franchise.representative.images')]),
            'animeListReview' => fn ($reviews) => $reviews->visibleTo($viewer)->withInteractionCounts($viewer)
                ->with(['animeList.anime.images', 'animeList.franchiseList.user', 'animeList.franchiseList.franchise.representative.images']),
            'reviewComment' => fn ($comments) => $comments->visibleTo($viewer),
        ])->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        return SavedTextResource::collection($items);
    }

    public function catalog(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'type' => ['sometimes', 'string', Rule::in(['anime', 'franchise', 'list', 'character'])],
            'folder_id' => ['sometimes', 'integer', 'min:0'],
        ]);
        $viewer = $request->user();
        $query = FavoriteShelf::items($viewer, $viewer);
        if (array_key_exists('folder_id', $data)) {
            if (isset($data['type']) && $data['type'] !== 'list') {
                throw ValidationException::withMessages(['folder_id' => 'Only list favorites can be organized into folders.']);
            }
            $data['type'] = 'list';
            if ((int) $data['folder_id'] === 0) {
                $query->whereNull('folder_id');
            } else {
                abort_unless($viewer->favoriteFolders()->whereKey($data['folder_id'])->exists(), 404);
                $query->where('folder_id', $data['folder_id']);
            }
        }
        if (isset($data['type'])) {
            $query->whereNotNull(['anime' => 'anime_id', 'franchise' => 'franchise_id', 'list' => 'franchise_list_id', 'character' => 'character_id'][$data['type']]);
        }

        return CatalogFavoriteResource::collection($this->catalogPage($query, $viewer));
    }

    /**
     * Uma página de favoritos como o leitor os vê, com as notas do próprio leitor.
     *
     * @param  Builder<CatalogFavorite>  $query
     * @return LengthAwarePaginator<int, CatalogFavorite>
     */
    private function catalogPage(Builder $query, User $viewer): LengthAwarePaginator
    {
        $items = $query->with([
            'anime' => fn ($animes) => $animes->forActiveProvider()->withoutHentai()->with('images')->withPublicFavoriteState($viewer),
            'franchise' => fn ($franchises) => $franchises->forActiveProvider()->withoutHentai()->with('representative.images')->withPublicFavoriteState($viewer),
            'character' => fn ($characters) => $characters->forActiveProvider()->withoutAdultOnly()->withImage()->withOrigin()->withPublicFavoriteState($viewer),
            'franchiseList' => fn ($lists) => $lists->visibleTo($viewer)->where('visibility', '<>', 'private')->with('franchise.representative.images')->withPublicFavoriteState($viewer),
        ])->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        $this->attachOwnScores($items->getCollection(), $viewer);

        return $items;
    }

    /**
     * A nota que a própria pessoa deu a cada anime e personagem da página.
     *
     * @param  Collection<int, CatalogFavorite>  $favorites
     */
    private function attachOwnScores(Collection $favorites, User $viewer): void
    {
        $franchiseIds = $favorites->pluck('franchise_id')->filter();
        $characterIds = $favorites->pluck('character_id')->filter();
        $franchiseScores = $franchiseIds->isEmpty() ? collect() : FranchiseList::where('user_id', $viewer->id)
            ->whereIn('franchise_id', $franchiseIds)->withAvg('seasons', 'score')->get()
            ->mapWithKeys(fn (FranchiseList $list): array => [$list->franchise_id => $list->effectiveScore()]);
        $characterScores = $characterIds->isEmpty() ? collect() : CharacterList::where('user_id', $viewer->id)
            ->whereIn('character_id', $characterIds)->pluck('score', 'character_id');
        foreach ($favorites as $favorite) {
            $score = $franchiseScores->get($favorite->franchise_id) ?? $characterScores->get($favorite->character_id);
            $favorite->setAttribute('viewer_score', $score === null ? null : (float) $score);
        }
    }

    public function updateCatalog(Request $request, CatalogFavorite $catalogFavorite): JsonResponse
    {
        abort_unless($catalogFavorite->user_id === $request->user()->id, 404);
        abort_unless($catalogFavorite->franchise_list_id !== null, 422, 'Only list favorites can be organized into folders.');
        $data = $request->validate(['folder_id' => ['present', 'nullable', 'integer', Rule::exists('favorite_folders', 'id')->where('user_id', $request->user()->id)]]);
        $catalogFavorite->update(['folder_id' => $data['folder_id']]);

        return response()->json(['data' => ['id' => $catalogFavorite->id, 'folder_id' => $catalogFavorite->folder_id]]);
    }

    public function destroyCatalog(Request $request, CatalogFavorite $catalogFavorite): JsonResponse
    {
        abort_unless($catalogFavorite->user_id === $request->user()->id, 404);
        $catalogFavorite->delete();

        return response()->json(['message' => 'Favorite removed.']);
    }

    public function destroyText(Request $request, ReviewInteraction $interaction): JsonResponse
    {
        abort_unless($interaction->user_id === $request->user()->id && $interaction->kind === ReviewInteractionKind::Favorite, 404);
        $interaction->delete();

        return response()->json(['message' => 'Saved text removed.']);
    }
}
