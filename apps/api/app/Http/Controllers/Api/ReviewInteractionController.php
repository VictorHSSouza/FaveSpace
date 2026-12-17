<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FeedItemResource;
use App\Http\Resources\ReviewCommentResource;
use App\Models\AnimeListReview;
use App\Models\CharacterListReview;
use App\Models\ContentReport;
use App\Models\FranchiseListReview;
use App\Models\ReviewComment;
use App\Models\User;
use App\Notifications\ReviewActivity;
use App\ReviewInteractionKind;
use App\Services\FeedCards;
use App\Services\QueryFilters;
use App\Services\ReviewAccessService;
use App\Services\ReviewMentions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewInteractionController extends Controller
{
    public function __construct(private ReviewAccessService $access) {}

    public function show(Request $request, string $kind, int $reviewId): JsonResponse
    {
        $review = $this->access->resolve($request->user(), $kind, $reviewId);
        $review = $review->newQuery()->withInteractionCounts($request->user())->withSavedState($request->user())->findOrFail($reviewId);
        $list = $this->access->ownerList($review);
        $interactions = $review->interactions()->where('user_id', $request->user()->id)->pluck('kind');
        $owner = $list?->user;

        return response()->json(['data' => [
            'id' => $review->id, 'visibility' => $review->visibility, 'review_publication_id' => $review->review_publication_id, 'version_number' => (int) $review->version_number, 'is_current' => (bool) $review->is_current, 'kind' => $kind, 'review' => $review->review, 'is_public' => $review->is_public,
            'contains_spoilers' => (bool) $review->contains_spoilers, 'franchise_id' => $kind === 'character' ? null : $list->franchise_id,
            'user' => ['id' => $list->user_id, 'name' => $owner->name, 'username' => $owner->username, 'avatar' => $owner->avatar],
            'comments_count' => (int) $review->comments_count, 'likes_count' => (int) $review->likes_count,
            'shares_count' => (int) $review->shares_count, 'viewer_liked' => $interactions->contains(ReviewInteractionKind::Like),
            'viewer_shared' => $interactions->contains(ReviewInteractionKind::Share), 'created_at' => $review->created_at,
            'viewer_favorited' => (bool) $review->viewer_favorited, 'favorite_id' => $review->favorite_id,
            // Só a tela da resenha pede o item (`?with=entry`): os outros usos seguem leves.
            ...($request->query('with') === 'entry' ? ['entry' => $this->entry($request, $kind, $review)] : []),
        ]]);
    }

    /**
     * The anime, season or character the review is about, in the feed format.
     * Only the current version carries it: older versions stay in the history.
     */
    private function entry(Request $request, string $kind, Model $review): ?array
    {
        $type = match ($kind) {
            'franchise' => 'franchise',
            'anime' => 'season',
            default => 'character',
        };
        $listId = match ($kind) {
            'franchise' => $review->franchise_list_id,
            'anime' => $review->anime_list_id,
            default => $review->character_list_id,
        };
        $model = FeedCards::loadEntries($request->user(), [$type => [$listId]])[$type][$listId] ?? null;
        if (! $model || $model->currentReview?->id !== $review->id) {
            return null;
        }

        return (new FeedItemResource($model))->resolve($request);
    }

    public function index(Request $request, string $kind, int $reviewId): AnonymousResourceCollection
    {
        $review = $this->access->resolve($request->user(), $kind, $reviewId);
        $comments = $review->comments()->visibleTo($request->user())->withSavedState($request->user())
            ->with('user:id,name,username,avatar')->orderBy('id')->paginate(25);
        ReviewMentions::load($comments->getCollection(), $request->user());

        return ReviewCommentResource::collection($comments);
    }

    /**
     * Quem dá para marcar num comentário: pessoas que podem ler a resenha. Primeiro quem já está
     * na conversa e quem você segue; depois o resto, pelo nome ou nome de usuário.
     */
    public function mentionable(Request $request, string $kind, int $reviewId): JsonResponse
    {
        $viewer = $request->user();
        $review = $this->access->resolve($viewer, $kind, $reviewId);
        $term = trim(ltrim((string) ($request->validate(['q' => ['nullable', 'string', 'max:50']])['q'] ?? ''), '@'));
        $owner = $this->access->ownerList($review)?->user_id;
        $thread = $review->comments()->visibleTo($viewer)->pluck('user_id')->push($owner)->filter()->unique()->values();
        $following = $viewer->following()->pluck('users.id');
        $close = $thread->merge($following)->unique()->values();

        $candidates = User::query()->active()->whereKeyNot($viewer->id)->whereNotIn('users.id', $viewer->blockedUserIds())
            ->when($term !== '', fn ($query) => QueryFilters::text($query, ['users.name', 'users.username'], $term))
            ->when($term === '', fn ($query) => $query->whereKey($close->all()))
            ->when($close->isNotEmpty(), fn ($query) => $query->orderByRaw('CASE WHEN users.id IN ('.$close->map(fn ($id) => (int) $id)->implode(',').') THEN 0 ELSE 1 END'))
            ->orderBy('users.name')->orderBy('users.id')->limit(30)->get(['id', 'name', 'username', 'avatar']);

        $people = $candidates->filter(fn (User $person) => $this->access->canRead($person, $kind, $reviewId))->take(8)->values();

        return response()->json(['data' => $people->map(fn (User $person) => [
            'id' => $person->id, 'name' => $person->name, 'username' => $person->username, 'avatar' => $person->avatar,
        ])]);
    }

    public function store(Request $request, string $kind, int $reviewId): JsonResponse
    {
        $review = $this->access->resolve($request->user(), $kind, $reviewId);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer'],
            'contains_spoilers' => ['sometimes', 'boolean'],
        ]);
        ReviewMentions::validate($data['body']);
        $parent = null;
        if (! empty($data['parent_id'])) {
            $parent = $review->comments()->visibleTo($request->user())->find($data['parent_id']);
            if (! $parent || $parent->parent_id !== null || $request->user()->hasBlockedInteractionWith($parent->user_id)) {
                throw ValidationException::withMessages(['parent_id' => 'Reply to a visible top-level comment on this review.']);
            }
        }
        $comment = DB::transaction(function () use ($request, $review, $data, $parent, $kind, $reviewId): ReviewComment {
            $comment = $review->comments()->create([
                'user_id' => $request->user()->id, 'body' => $data['body'],
                'parent_id' => $parent?->id, 'contains_spoilers' => $data['contains_spoilers'] ?? false,
            ]);
            $recipients = collect([$this->access->ownerList($review)->user, $parent?->user])->filter()->unique('id');
            foreach ($recipients as $recipient) {
                if ($recipient->id !== $request->user()->id && ! $recipient->hasBlockedInteractionWith($request->user()->id)) {
                    $recipient->notify(new ReviewActivity($kind, $reviewId, $request->user()->id, 'comment', $comment->id));
                }
            }
            // Quem já recebe "comentou" não recebe também "marcou você".
            ReviewMentions::notify($request->user(), $kind, $reviewId, $comment, ReviewMentions::ids($comment->body), $recipients->pluck('id')->all());

            return $comment;
        });
        $comment->load('user:id,name,username,avatar');
        ReviewMentions::load([$comment], $request->user());

        return (new ReviewCommentResource($comment))->response()->setStatusCode(201);
    }

    public function update(Request $request, ReviewComment $comment): ReviewCommentResource
    {
        abort_unless($comment->reviewTarget(), 404);
        $this->access->authorize($request->user(), $comment->reviewTarget());
        abort_unless($comment->user_id === $request->user()->id, 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000'], 'contains_spoilers' => ['sometimes', 'boolean']]);
        ReviewMentions::validate($data['body']);
        $before = ReviewMentions::ids($comment->body);
        $comment->update($data);
        // Ao editar, só quem foi marcado agora recebe aviso.
        $target = $comment->reviewTarget();
        $kind = $target instanceof CharacterListReview ? 'character' : ($target instanceof AnimeListReview ? 'anime' : 'franchise');
        ReviewMentions::notify($request->user(), $kind, $target->id, $comment, array_values(array_diff(ReviewMentions::ids($comment->body), $before)));
        $comment->load('user:id,name,username,avatar');
        ReviewMentions::load([$comment], $request->user());

        return new ReviewCommentResource($comment);
    }

    public function destroy(Request $request, ReviewComment $comment): JsonResponse
    {
        abort_unless($comment->reviewTarget(), 404);
        $this->access->authorize($request->user(), $comment->reviewTarget());
        abort_unless($comment->user_id === $request->user()->id, 403);
        $comment->delete();

        return response()->json(['message' => 'Comment deleted.']);
    }

    public function interact(Request $request, string $kind, int $reviewId, string $interaction): JsonResponse
    {
        $action = ReviewInteractionKind::tryFrom($interaction);
        abort_unless($action, 404);
        $review = $this->access->resolve($request->user(), $kind, $reviewId);
        if ($action === ReviewInteractionKind::Share) {
            $list = $this->access->ownerList($review);
            abort_if($review->visibility === 'private' || $list->visibility === 'private', 403);
        }
        $record = $review->interactions()->firstOrCreate(['user_id' => $request->user()->id, 'kind' => $interaction]);
        if ($action === ReviewInteractionKind::Favorite) {
            return response()->json(['data' => ['kind' => 'favorite', 'favorite_id' => $record->id, 'viewer_favorited' => true]]);
        }
        $owner = $this->access->ownerList($review)->user;
        if ($record->wasRecentlyCreated && $owner->id !== $request->user()->id) {
            $owner->notify(new ReviewActivity($kind, $reviewId, $request->user()->id, $interaction));
        }

        return response()->json(['data' => ['kind' => $interaction, 'review_kind' => $kind, 'review_id' => $reviewId, 'count' => $review->interactions()->where('kind', $interaction)->count()]]);
    }

    public function uninteract(Request $request, string $kind, int $reviewId, string $interaction): JsonResponse
    {
        abort_unless(ReviewInteractionKind::tryFrom($interaction), 404);
        $review = $this->access->resolve($request->user(), $kind, $reviewId);
        $review->interactions()->where('user_id', $request->user()->id)->where('kind', $interaction)->delete();

        return response()->json(['message' => 'Interaction removed.']);
    }

    public function report(Request $request, string $kind, int $reviewId): JsonResponse
    {
        $review = $this->access->resolve($request->user(), $kind, $reviewId);

        return $this->createReport($request, $review);
    }

    public function reportComment(Request $request, ReviewComment $comment): JsonResponse
    {
        abort_unless(ReviewComment::visibleTo($request->user())->whereKey($comment->id)->exists(), 404);

        return $this->createReport($request, $comment);
    }

    private function createReport(Request $request, Model $target): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        [$type, $column] = match (true) {
            $target instanceof FranchiseListReview => ['franchise_review', 'franchise_list_review_id'],
            $target instanceof AnimeListReview => ['anime_review', 'anime_list_review_id'],
            $target instanceof CharacterListReview => ['character_review', 'character_list_review_id'],
            default => ['review_comment', 'review_comment_id'],
        };
        $report = ContentReport::firstOrCreate([
            'original_target_type' => $type, 'original_target_id' => $target->id,
            'user_id' => $request->user()->id,
        ], ['reason' => $data['reason'], 'status' => 'open', $column => $target->id]);

        return response()->json(['data' => ['id' => $report->id, 'status' => $report->status]], 201);
    }
}
