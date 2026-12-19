<?php

namespace App\Services;

use App\Notifications\AchievementUnlocked;
use App\Notifications\ChallengeNotice;
use App\Notifications\CloseFriendInvited;
use App\Notifications\CollectionItemAdded;
use App\Notifications\FollowAccepted;
use App\Notifications\FollowedPersonActivity;
use App\Notifications\FollowRequested;
use App\Notifications\ListFavorited;
use App\Notifications\NewFollower;
use App\Notifications\QuoteReviewed;
use App\Notifications\ReviewActivity;
use App\Notifications\SeasonPremiering;
use App\Notifications\WeeklySummary;
use Illuminate\Support\Facades\DB;

class NotificationVisibility
{
    public function references(string $type, array $data): array
    {
        $references = array_fill_keys(['social_kind', 'actor_id', 'franchise_list_review_id', 'anime_list_review_id', 'review_comment_id', 'franchise_list_id'], null);
        $actor = $this->positiveId($data['actor_id'] ?? null);
        $references['actor_id'] = $actor && DB::table('users')->where('id', $actor)->exists() ? $actor : null;
        if (in_array($type, [FollowRequested::class, FollowAccepted::class, NewFollower::class], true)) {
            $request = $type === FollowRequested::class;
            $column = $request ? 'follow_request_id' : 'follow_id';
            $id = $this->positiveId($data[$column] ?? null);
            $table = $request ? 'follow_requests' : 'follows';
            $references['social_kind'] = match ($type) {
                FollowRequested::class => 'follow_requested',
                FollowAccepted::class => 'follow_accepted',
                NewFollower::class => 'new_follower',
            };
            $references[$column] = $id && DB::table($table)->where('id', $id)->exists() ? $id : null;

            return $references;
        }
        if ($type === CloseFriendInvited::class) {
            $id = $this->positiveId($data['membership_id'] ?? null);
            $references['social_kind'] = 'close_friend_invitation';
            $references['close_friend_membership_id'] = $id && DB::table('close_friend_memberships')->where('id', $id)->exists() ? $id : null;

            return $references;
        }
        if ($type === AchievementUnlocked::class) {
            $references['social_kind'] = 'achievement';

            return $references;
        }
        if ($type === ChallengeNotice::class && in_array($data['action'] ?? null, ChallengeNotice::ACTIONS, true)) {
            $id = $this->positiveId($data['challenge_id'] ?? null);
            $references['social_kind'] = in_array($data['action'], ['approved', 'rejected'], true) ? 'challenge_suggestion' : 'challenge_'.$data['action'];
            $references['challenge_id'] = $id && DB::table('challenges')->where('id', $id)->exists() ? $id : null;

            return $references;
        }
        if ($type === QuoteReviewed::class && in_array($data['action'] ?? null, QuoteReviewed::ACTIONS, true)) {
            $id = $this->positiveId($data['character_quote_id'] ?? null);
            $references['social_kind'] = 'quote_suggestion';
            $references['character_quote_id'] = $id && DB::table('character_quotes')->where('id', $id)->exists() ? $id : null;

            return $references;
        }
        if ($type === WeeklySummary::class) {
            $references['social_kind'] = 'weekly_summary';

            return $references;
        }
        if ($type === CollectionItemAdded::class) {
            $id = $this->positiveId($data['collection_id'] ?? null);
            $references['social_kind'] = 'collection_item';
            $references['collection_id'] = $id && DB::table('collections')->where('id', $id)->exists() ? $id : null;

            return $references;
        }
        if ($type === SeasonPremiering::class) {
            $list = $this->positiveId($data['catalog_list_id'] ?? null);
            $anime = $this->positiveId($data['anime_id'] ?? null);
            $references['social_kind'] = 'season_premiere';
            $references['franchise_list_id'] = $list && DB::table('franchise_lists')->where('id', $list)->exists() ? $list : null;
            $references['anime_id'] = $anime && DB::table('animes')->where('id', $anime)->exists() ? $anime : null;

            return $references;
        }
        if ($type === ListFavorited::class) {
            $id = $this->positiveId($data['catalog_list_id'] ?? null);
            $references['social_kind'] = 'list_favorite';
            $references['franchise_list_id'] = $id && DB::table('franchise_lists')->where('id', $id)->exists() ? $id : null;

            return $references;
        }
        if ($type === FollowedPersonActivity::class) {
            $references['social_kind'] = 'followed_activity';
            $review = $this->positiveId($data['review_id'] ?? null);
            if ($review) {
                [$column, $table] = match ($data['subject_type'] ?? null) {
                    'franchise' => ['franchise_list_review_id', 'franchise_list_reviews'],
                    'season' => ['anime_list_review_id', 'anime_list_reviews'],
                    default => ['character_list_review_id', 'character_list_reviews'],
                };
                $references[$column] = DB::table($table)->where('id', $review)->exists() ? $review : null;

                return $references;
            }
            $list = $this->positiveId($data['catalog_list_id'] ?? null);
            $anime = $this->positiveId($data['anime_id'] ?? null);
            $references['franchise_list_id'] = $list && DB::table('franchise_lists')->where('id', $list)->exists() ? $list : null;
            $references['anime_id'] = $anime && DB::table('animes')->where('id', $anime)->exists() ? $anime : null;

            return $references;
        }
        if ($type !== ReviewActivity::class || ! in_array($data['action'] ?? null, ['like', 'share', 'comment', 'mention'], true)) {
            return $references;
        }
        $references['social_kind'] = 'review_'.$data['action'];
        $column = match ($data['review_kind'] ?? null) {
            'franchise' => 'franchise_list_review_id',
            'anime' => 'anime_list_review_id',
            'character' => 'character_list_review_id',
            default => null,
        };
        $id = $this->positiveId($data['review_id'] ?? null);
        $table = $column === 'character_list_review_id' ? 'character_list_reviews' : ($column === 'franchise_list_review_id' ? 'franchise_list_reviews' : 'anime_list_reviews');
        if (! $column || ! $id || ! DB::table($table)->where('id', $id)->exists()) {
            return $references;
        }
        $references[$column] = $id;
        if (in_array($data['action'], ['comment', 'mention'], true)) {
            $comment = $this->positiveId($data['comment_id'] ?? null);
            $references['review_comment_id'] = $comment && DB::table('review_comments')->where('id', $comment)->where($column, $id)->exists() ? $comment : null;
        }

        return $references;
    }

    private function positiveId(mixed $value): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }
}
