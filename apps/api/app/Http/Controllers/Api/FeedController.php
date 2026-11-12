<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FeedItemResource;
use App\Models\FranchiseList;
use Illuminate\Http\Request;

class FeedController extends Controller
{
    public function index(Request $request)
    {
        $followingIds = $request->user()->following()->select('users.id');

        $items = FranchiseList::with([
            'user',
            'franchise.representative.images',
            'status',
            'currentReview' => fn ($reviews) => $reviews->visibleTo($request->user())->withVersionState(),
        ])
            ->available()
            ->withPublicFavoriteState($request->user())
            ->withAvg('seasons', 'score')
            ->whereIn('user_id', $followingIds)
            ->whereNotIn('user_id', $request->user()->blockedUserIds())
            ->visibleTo($request->user())
            ->latest('updated_at')
            ->orderByDesc('id')
            ->paginate(25);

        return FeedItemResource::collection($items);
    }
}
