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
        $followingIds = $request->user()->following()->pluck('users.id');

        if ($followingIds->isEmpty()) {
            return FeedItemResource::collection(collect());
        }

        $items = FranchiseList::with([
            'user',
            'franchise.representative.images',
            'status',
            'publicReviews',
        ])
            ->whereIn('user_id', $followingIds)
            ->where('is_public', true)
            ->latest('updated_at')
            ->paginate(25);

        return FeedItemResource::collection($items);
    }
}
