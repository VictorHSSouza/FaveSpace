<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\SocialNotification;
use App\Services\ChallengeNotices;
use App\Services\CollectionNotices;
use App\Services\FollowedActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Montar a consulta de visibilidade custa caro ao banco; sem aviso nenhum, ela é dispensada.
        $items = $request->user()->notifications()->exists()
            ? $this->visible($request)->orderByDesc('created_at')->orderByDesc('id')->paginate(25)
            : new LengthAwarePaginator(new Collection, 0, 25, LengthAwarePaginator::resolveCurrentPage(), ['path' => $request->url()]);
        $this->loadTargets($items->getCollection(), $request);
        $items->setCollection($items->getCollection()->map(
            fn (SocialNotification $notification) => (new NotificationResource($notification))->resolve($request),
        ));

        return response()->json($items);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        // O caso comum (nada novo) não precisa conferir a visibilidade de cada aviso.
        $unread = $request->user()->unreadNotifications()->exists()
            ? $this->visible($request)->whereNull('read_at')->count()
            : 0;

        return response()->json(['data' => ['unread' => $unread]]);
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
    private function loadTargets(Collection $items, Request $request): void
    {
        $uses = fn (string $column): bool => $items->contains(fn (SocialNotification $item) => $item->{$column} !== null);
        $activity = $items->contains('social_kind', 'followed_activity');
        $relations = array_filter([
            'actor:id,name,username,avatar,visibility' => $uses('actor_id'),
            'franchiseListReview.franchiseList:id,user_id,franchise_id' => $uses('franchise_list_review_id'),
            'animeListReview.animeList.franchiseList:id,user_id,franchise_id' => $uses('anime_list_review_id'),
            'characterListReview.characterList:id,user_id,character_id' => $uses('character_list_review_id'),
            'franchiseList:id,user_id,franchise_id' => $uses('franchise_list_id'),
            'anime:id,title,title_english,type,start_date' => $uses('anime_id'),
            'anime.images' => $uses('anime_id'),
            'franchiseListReview.franchiseList.franchise:id,title,title_english' => $activity && $uses('franchise_list_review_id'),
            'animeListReview.animeList.anime:id,title,title_english' => $activity && $uses('anime_list_review_id'),
            'characterListReview.characterList.character:id,name' => $activity && $uses('character_list_review_id'),
            'franchiseList.franchise:id,title,title_english' => $activity && $uses('franchise_list_id'),
            'collection:id,title' => $uses('collection_id'),
            'characterQuote:id,character_id' => $uses('character_quote_id'),
            'characterQuote.character:id,name' => $uses('character_quote_id'),
            'reviewComment:id,body' => $uses('review_comment_id'),
        ]);
        $items->load(array_keys($relations));

        // "Seguir de volta" precisa saber se eu já sigo, ou já pedi para seguir, quem chegou.
        $followers = $items->where('social_kind', 'new_follower')->pluck('actor')->filter();
        if ($followers->isNotEmpty()) {
            (new Collection($followers->unique('id')->all()))->loadExists([
                'followers as viewer_follows' => fn ($users) => $users->where('follows.follower_id', $request->user()->id),
                'followRequests as viewer_follow_requested' => fn ($requests) => $requests->where('requester_id', $request->user()->id),
            ]);
        }
        foreach (FollowedActivity::extras($request->user(), $items->toBase()) as $id => $more) {
            $items->firstWhere('id', $id)?->setAttribute('activity_more', $more);
        }
        foreach (CollectionNotices::summaries($items->toBase()) as $id => $summary) {
            $items->firstWhere('id', $id)?->setAttribute('collection_summary', $summary);
        }
        foreach (ChallengeNotices::summaries($items->toBase()) as $id => $summary) {
            $items->firstWhere('id', $id)?->setAttribute('challenge_summary', $summary);
        }
    }
}
