<?php

namespace App\Services;

use App\Jobs\NotifyFollowedActivity;
use App\Models\AnimeList;
use App\Models\CharacterList;
use App\Models\FeedEvent;
use App\Models\Follow;
use App\Models\FranchiseList;
use App\Models\SocialNotification;
use App\Models\User;
use App\Notifications\FollowedPersonActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Avisos de quem tem o sininho ligado (`follows.notify_activity`). Só resenha nova e conclusão
 * avisam, com as regras de App\Services\FeedEvents para não repetir por correções. Cada pessoa
 * gera no máximo um aviso a cada GROUP_HOURS; o que ela fizer nesse tempo aparece somado nele.
 */
class FollowedActivity
{
    public const KINDS = ['reviewed', 'completed'];

    /** Tempo para quem agiu desfazer, escrever a resenha ou mudar a privacidade antes do aviso. */
    public const DELAY_MINUTES = 5;

    public const GROUP_HOURS = 6;

    public static function recorded(FeedEvent $event): void
    {
        // Importações criam eventos com a data original: o que é antigo não é novidade.
        if (! in_array($event->kind, self::KINDS, true) || $event->occurred_at->lt(now()->subDay())
            || ! self::followers($event->user_id)->exists()) {
            return;
        }
        NotifyFollowedActivity::dispatch($event->id)->delay(now()->addMinutes(self::DELAY_MINUTES));
    }

    public function notify(FeedEvent $event): void
    {
        // Concluiu e já escreveu a resenha: o aviso fala da resenha, para quem puder ver.
        $review = $event->kind === 'completed' ? FeedEvent::query()
            ->where(['subject_type' => $event->subject_type, 'subject_id' => $event->subject_id, 'kind' => 'reviewed'])
            ->where('occurred_at', '>=', $event->occurred_at->copy()->subMinutes(self::DELAY_MINUTES))->latest('id')->first() : null;
        $choices = collect([$review, $event])->filter()->values();

        self::followers($event->user_id)->with('follower')->chunkById(200, function (Collection $follows) use ($choices): void {
            foreach ($follows as $follow) {
                $reader = $follow->follower;
                if (! $reader || $reader->suspended_at !== null) {
                    continue;
                }
                $visible = FeedCards::allowed($choices, FeedCards::visible($reader, $choices));
                $notice = $visible === [] ? null : $this->notice($visible[0]);
                if ($notice && $this->claim($follow)) {
                    $reader->notify($notice);
                }
            }
        });
    }

    /**
     * Quantas outras novidades da mesma pessoa cada aviso soma, só as que o leitor pode ver agora.
     *
     * @param  Collection<int, SocialNotification>  $items
     * @return array<string, int> por id do aviso
     */
    public static function extras(User $viewer, Collection $items): array
    {
        $windows = $items->where('social_kind', 'followed_activity')->filter(fn (SocialNotification $item) => isset($item->data['occurred_at']))
            ->mapWithKeys(fn (SocialNotification $item) => [$item->id => [
                'user' => $item->actor_id, 'subject' => $item->data['subject_type'].':'.$item->data['subject_id'],
                'from' => Carbon::parse($item->data['occurred_at']), 'to' => Carbon::parse($item->data['occurred_at'])->addHours(self::GROUP_HOURS),
            ]]);
        if ($windows->isEmpty()) {
            return [];
        }
        $events = FeedEvent::query()->whereIn('kind', self::KINDS)->where(function (Builder $query) use ($windows): void {
            foreach ($windows as $window) {
                $query->orWhere(fn (Builder $one) => $one->where('user_id', $window['user'])->whereBetween('occurred_at', [$window['from'], $window['to']]));
            }
        })->orderByDesc('id')->limit(500)->get();
        $events = collect(FeedCards::allowed($events, FeedCards::visible($viewer, $events)));

        return $windows->map(fn (array $window) => $events
            ->filter(fn (FeedEvent $event) => $event->user_id === $window['user'] && $event->occurred_at->between($window['from'], $window['to']))
            ->map(fn (FeedEvent $event) => $event->subject_type.':'.$event->subject_id)
            ->unique()->reject(fn (string $subject) => $subject === $window['subject'])->count())->all();
    }

    /** Uma versão nova da resenha: o aviso passa a apontar para ela, em vez de sumir com a antiga. */
    public static function reviewReplaced(string $column, int $publicationId, string $table, int $currentId): void
    {
        SocialNotification::query()->where('social_kind', 'followed_activity')
            ->whereIn($column, fn ($versions) => $versions->select('id')->from($table)->where('review_publication_id', $publicationId)->where('id', '<>', $currentId))
            ->update([$column => $currentId]);
    }

    /** @return Builder<Follow> */
    private static function followers(int $userId): Builder
    {
        return Follow::query()->where('following_id', $userId)->where('notify_activity', true);
    }

    /** Reserva a vez: um aviso por pessoa em cada intervalo, mesmo com duas atividades ao mesmo tempo. */
    private function claim(Follow $follow): bool
    {
        return Follow::query()->whereKey($follow->id)->where('notify_activity', true)
            ->where(fn (Builder $query) => $query->whereNull('activity_notified_at')->orWhere('activity_notified_at', '<=', now()->subHours(self::GROUP_HOURS)))
            ->toBase()->update(['activity_notified_at' => now()]) === 1;
    }

    private function notice(FeedEvent $event): ?FollowedPersonActivity
    {
        $entry = match ($event->subject_type) {
            'franchise' => FranchiseList::find($event->subject_id),
            'season' => AnimeList::find($event->subject_id),
            'character' => CharacterList::find($event->subject_id),
            default => null,
        };
        if ($event->kind === 'reviewed') {
            $review = $entry?->currentReview()->value($entry->currentReview()->getRelated()->getQualifiedKeyName());

            return $review ? new FollowedPersonActivity($event, (int) $review, null, null) : null;
        }
        // Desmarcado antes do aviso: não é mais novidade.
        if ($entry?->completed_at === null) {
            return null;
        }

        return new FollowedPersonActivity($event, null, $entry instanceof AnimeList ? $entry->franchise_list_id : $entry->id, $entry instanceof AnimeList ? $entry->anime_id : null);
    }
}
