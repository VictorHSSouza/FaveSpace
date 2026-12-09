<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\SocialNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = $this->visible($request)->orderByDesc('created_at')->orderByDesc('id')->paginate(25);
        $this->loadTargets($items->getCollection());
        $items->setCollection($items->getCollection()->map(
            fn (SocialNotification $notification) => (new NotificationResource($notification))->resolve($request),
        ));

        return response()->json($items);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread' => $this->visible($request)->whereNull('read_at')->count()]]);
    }

    public function update(Request $request, string $notification): JsonResponse
    {
        $item = $this->visible($request)->findOrFail($notification);
        $item->markAsRead();

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function readAll(Request $request): JsonResponse
    {
        $updated = $this->visible($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => 'Notifications marked as read.', 'data' => ['updated' => $updated]]);
    }

    /**
     * Notificações do usuário que ainda fazem sentido para ele (alvo visível, autor ativo).
     */
    private function visible(Request $request): Builder
    {
        return $request->user()->notifications()->reorder()->visibleTo($request->user())->getQuery();
    }

    /**
     * Carrega só as relações que a página usa, para o número de consultas não crescer por item.
     *
     * @param  Collection<int, SocialNotification>  $items
     */
    private function loadTargets(Collection $items): void
    {
        $uses = fn (string $column): bool => $items->contains(fn (SocialNotification $item) => $item->{$column} !== null);
        $relations = array_filter([
            'actor:id,name,username,avatar' => $uses('actor_id'),
            'franchiseListReview.franchiseList:id,user_id' => $uses('franchise_list_review_id'),
            'animeListReview.animeList.franchiseList:id,user_id' => $uses('anime_list_review_id'),
            'characterListReview.characterList:id,user_id,character_id' => $uses('character_list_review_id'),
            'franchiseList:id,user_id' => $uses('franchise_list_id'),
            'anime:id,title,title_english,type,start_date' => $uses('anime_id'),
            'anime.images' => $uses('anime_id'),
            'reviewComment:id,body' => $uses('review_comment_id'),
        ]);
        $items->load(array_keys($relations));
    }
}
