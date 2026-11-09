<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FranchiseList;
use App\Models\ReviewComment;
use App\Services\ReviewAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private ReviewAccessService $access) {}

    public function index(Request $request): JsonResponse
    {
        $items = $request->user()->notifications()->orderByDesc('id')->paginate(25);
        $items->setCollection($items->getCollection()->filter(fn ($notification) => $this->visible($request, $notification->data))->values()
            ->map(fn ($notification) => ['id' => $notification->id, 'data' => $notification->data, 'read_at' => $notification->read_at, 'created_at' => $notification->created_at]));

        return response()->json($items);
    }

    public function update(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->findOrFail($notification);
        abort_unless($this->visible($request, $item->data), 404);
        $item->markAsRead();

        return response()->json(['message' => 'Notification marked as read.']);
    }

    private function visible(Request $request, array $data): bool
    {
        if (isset($data['catalog_list_id'], $data['actor_id'])) {
            return $request->user()->can('anime.view')
                && ! $request->user()->hasBlockedInteractionWith((int) $data['actor_id'])
                && FranchiseList::available()->whereKey($data['catalog_list_id'])->where('is_public', true)
                    ->whereNotIn('user_id', $request->user()->blockedUserIds())->exists();
        }
        if (! empty($data['comment_id']) && ! ReviewComment::whereKey($data['comment_id'])->whereNull('hidden_at')->exists()) {
            return false;
        }

        return isset($data['review_kind'], $data['review_id'], $data['actor_id'])
            && ! $request->user()->hasBlockedInteractionWith((int) $data['actor_id'])
            && $this->access->canRead($request->user(), $data['review_kind'], (int) $data['review_id']);
    }
}
