<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewCommentResource;
use App\Models\AnimeListReview;
use App\Models\CharacterListReview;
use App\Models\ContentReport;
use App\Models\FranchiseListReview;
use App\Models\ReviewComment;
use App\Notifications\ReviewActivity;
use App\ReviewInteractionKind;
use App\Services\ReviewAccessService;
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

        return response()->json(['data' => [
            'id' => $review->id, 'visibility' => $review->visibility, 'review_publication_id' => $review->review_publication_id, 'version_number' => (int) $review->version_number, 'is_current' => (bool) $review->is_current, 'kind' => $kind, 'review' => $review->review, 'is_public' => $review->is_public,
            'user' => ['id' => $list->user_id, 'name' => $list->user->name],
            'comments_count' => (int) $review->comments_count, 'likes_count' => (int) $review->likes_count,
            'shares_count' => (int) $review->shares_count, 'viewer_liked' => $interactions->contains(ReviewInteractionKind::Like),
            'viewer_shared' => $interactions->contains(ReviewInteractionKind::Share), 'created_at' => $review->created_at,
            'viewer_favorited' => (bool) $review->viewer_favorited, 'favorite_id' => $review->favorite_id,
        ]]);
    }

    public function index(Request $request, string $kind, int $reviewId): AnonymousResourceCollection
    {
        $review = $this->access->resolve($request->user(), $kind, $reviewId);
        $comments = $review->comments()->visibleTo($request->user())->withSavedState($request->user())
            ->with('user:id,name,username,avatar')->orderBy('id')->paginate(25);

        return ReviewCommentResource::collection($comments);
    }

    public function store(Request $request, string $kind, int $reviewId): JsonResponse
    {
        $review = $this->access->resolve($request->user(), $kind, $reviewId);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer'],
            'contains_spoilers' => ['sometimes', 'boolean'],
        ]);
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

            return $comment;
        });

        return (new ReviewCommentResource($comment->load('user:id,name,username,avatar')))->response()->setStatusCode(201);
    }

    public function update(Request $request, ReviewComment $comment): ReviewCommentResource
    {
        abort_unless($comment->reviewTarget(), 404);
        $this->access->authorize($request->user(), $comment->reviewTarget());
        abort_unless($comment->user_id === $request->user()->id, 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000'], 'contains_spoilers' => ['sometimes', 'boolean']]);
        $comment->update($data);

        return new ReviewCommentResource($comment->load('user:id,name,username,avatar'));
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
