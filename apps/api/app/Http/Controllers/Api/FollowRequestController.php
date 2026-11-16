<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FollowRequest;
use App\Services\FollowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FollowRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['direction' => ['sometimes', Rule::in(['sent', 'received'])]]);
        $column = ($data['direction'] ?? 'received') === 'sent' ? 'requester_id' : 'target_id';
        $items = FollowRequest::availableTo($request->user())->where($column, $request->user()->id)
            ->with(['requester:id,name,username,avatar', 'target:id,name,username,avatar'])
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        return response()->json($items);
    }

    public function update(Request $request, FollowRequest $followRequest, FollowService $follows): JsonResponse
    {
        abort_unless($followRequest->target_id === $request->user()->id, 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['accepted', 'declined'])]]);
        $follows->decide($followRequest, $request->user(), $data['decision']);

        return response()->json(['message' => $data['decision'] === 'accepted' ? 'Follow request accepted.' : 'Follow request declined.']);
    }
}
