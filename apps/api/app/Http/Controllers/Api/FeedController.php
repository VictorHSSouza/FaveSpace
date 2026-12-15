<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FeedItemResource;
use App\Models\AnimeList;
use App\Models\ChallengeEntry;
use App\Models\CharacterList;
use App\Models\FranchiseList;
use App\Services\FeedCards;
use App\Services\FeedRanking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FeedController extends Controller
{
    public function index(Request $request)
    {
        // Com `tab`, o feed novo (eventos, cursor e cartões agrupados); sem, o formato antigo por
        // página, mantido até a tela nova entrar.
        if ($request->has('tab')) {
            $data = $request->validate([
                'tab' => ['required', Rule::in(['for_you', 'following'])],
                'cursor' => ['nullable', 'string', 'max:120'],
            ]);

            $cursor = $data['cursor'] ?? null;

            return response()->json($data['tab'] === 'for_you'
                ? app(FeedRanking::class)->forYou($request->user(), $cursor, $request)
                : app(FeedCards::class)->following($request->user(), $cursor, $request));
        }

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
        $models = FeedCards::loadEntries($viewer, $ids->map(fn ($rows) => $rows->pluck('id')->all())->all());
        $items->setCollection($items->getCollection()->map(fn ($row) => match ($row->feed_kind) {
            'character' => $models['character']->get($row->id),
            'challenge' => $models['challenge']->get($row->id),
            'season' => $models['season']->get($row->id),
            default => $models['franchise']->get($row->id),
        }));

        return FeedItemResource::collection($items);
    }
}
