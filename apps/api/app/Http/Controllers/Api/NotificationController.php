<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = $request->user()->notifications()->reorder()->visibleTo($request->user())
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25);
        $items->setCollection($items->getCollection()->map(fn ($notification) => [
            'id' => $notification->id, 'data' => $notification->data,
            'read_at' => $notification->read_at, 'created_at' => $notification->created_at,
        ]));

        return response()->json($items);
    }

    public function update(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->visibleTo($request->user())->findOrFail($notification);
        $item->markAsRead();

        return response()->json(['message' => 'Notification marked as read.']);
    }
}
