<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FeedItemResource;
use App\Models\AnimeList;
use App\Models\ChallengeEntry;
use App\Models\CharacterList;
use App\Models\FranchiseList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeedController extends Controller
{
    public function index(Request $request)
    {
        $followingIds = $request->user()->following()->select('users.id');

        $viewer = $request->user();
        $franchises = FranchiseList::visibleTo($viewer)->whereIn('user_id', $followingIds)
            ->selectRaw("franchise_lists.id AS id, 'franchise' AS feed_kind, franchise_lists.updated_at AS activity_at");
        $characters = CharacterList::visibleTo($viewer)->whereIn('user_id', $followingIds)
            ->whereNotNull('review_updated_at')->whereHas('currentReview', fn ($reviews) => $reviews->visibleTo($viewer))
            ->selectRaw("character_lists.id AS id, 'character' AS feed_kind, character_lists.review_updated_at AS activity_at");
        $seasons = AnimeList::whereNotNull('review_updated_at')
            ->whereHas('franchiseList', fn ($lists) => $lists->visibleTo($viewer)->whereIn('user_id', $followingIds))
            ->whereHas('currentReview', fn ($reviews) => $reviews->visibleTo($viewer))
            ->selectRaw("anime_lists.id AS id, 'season' AS feed_kind, anime_lists.review_updated_at AS activity_at");
        $challenges = ChallengeEntry::visibleTo($viewer)->whereIn('challenge_entries.user_id', $followingIds)
            ->selectRaw("challenge_entries.id AS id, 'challenge' AS feed_kind, challenge_entries.updated_at AS activity_at");
        $items = DB::query()->fromSub($franchises->unionAll($characters)->unionAll($seasons)->unionAll($challenges), 'feed_items')
            ->orderByDesc('activity_at')->orderByDesc('feed_kind')->orderByDesc('id')->paginate(25);
        $ids = $items->getCollection()->groupBy('feed_kind');
        $franchiseModels = FranchiseList::whereIn('id', ($ids->get('franchise') ?? collect())->pluck('id'))->with([
            'user', 'franchise.representative.images', 'status',
            'currentReview' => fn ($reviews) => $reviews->visibleTo($viewer)->withInteractionCounts($viewer)->withSavedState($viewer),
        ])->withPublicFavoriteState($viewer)->withAvg('seasons', 'score')->get()->keyBy('id');
        $characterModels = CharacterList::whereIn('id', ($ids->get('character') ?? collect())->pluck('id'))->with([
            'user', 'character' => fn ($characters) => $characters->withImage(), 'currentReview' => fn ($reviews) => $reviews->visibleTo($viewer)->withInteractionCounts($viewer)->withSavedState($viewer),
        ])->get()->keyBy('id');
        $seasonModels = AnimeList::whereIn('id', ($ids->get('season') ?? collect())->pluck('id'))->with([
            'franchiseList.user', 'franchiseList.franchise.representative.images', 'anime.images', 'status',
            'currentReview' => fn ($reviews) => $reviews->visibleTo($viewer)->withInteractionCounts($viewer)->withSavedState($viewer),
        ])->get()->keyBy('id');
        $challengeModels = ChallengeEntry::whereIn('id', ($ids->get('challenge') ?? collect())->pluck('id'))->with([
            'user', 'challenge', 'picks.characters' => fn ($characters) => $characters->withImage()->withOrigin(),
        ])->get()->keyBy('id');
        $items->setCollection($items->getCollection()->map(fn ($row) => match ($row->feed_kind) {
            'character' => $characterModels->get($row->id),
            'challenge' => $challengeModels->get($row->id),
            'season' => $seasonModels->get($row->id),
            default => $franchiseModels->get($row->id),
        }));

        return FeedItemResource::collection($items);
    }
}
