<?php

namespace App\Services;

use App\Models\AnimeList;
use App\Models\CharacterList;
use App\Models\FeedEvent;
use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aba "Para você": atividade dos últimos 30 dias de quem a pessoa segue e resenhas públicas
 * (entrada e resenha públicas, perfil público) de quem ela não segue, ordenadas por
 * proximidade, gosto em comum, reações e tempo.
 *
 * - Pontos: tempo (meia-vida de 48 horas) × (1 + 2·proximidade + 1,5·gosto + log(1 + curtidas
 *   + 2·comentários)). Proximidade: segue = 1, segue de volta +0,5, amigo próximo +0,5. Gosto: o
 *   quanto a compatibilidade passa de 50%. Com poucos usuários, as reações pesam mais que o resto.
 * - Variedade: a cada 20 cartões, no máximo 2 da mesma pessoa e 1 do mesmo anime ou personagem.
 * - Sem repetição ao rolar: a primeira página monta até 200 cartões e guarda a lista por 15
 *   minutos; o cursor aponta a posição nela. A visibilidade é conferida de novo em cada página.
 * - Cada cartão traz o motivo: following, taste, trending ou community.
 */
class FeedRanking
{
    public const DAYS = 30;

    public const FOLLOWED_POOL = 600;

    public const COMMUNITY_POOL = 300;

    public const SNAPSHOT = 200;

    public const MINUTES = 15;

    public const HALF_LIFE_HOURS = 48;

    public const PER_PERSON = 2;

    public const PER_TITLE = 1;

    public function __construct(private FeedCards $cards, private TasteCompatibility $taste) {}

    /** @return array{data: list<array<string, mixed>>, meta: array{next_cursor: string|null}} */
    public function forYou(User $viewer, ?string $cursor, Request $request): array
    {
        if ($cursor === null || $cursor === '') {
            $token = Str::random(20);
            $offset = 0;
            $snapshot = $this->build($viewer);
            Cache::put(self::key($viewer, $token), $snapshot, now()->addMinutes(self::MINUTES));
        } else {
            [$token, $offset] = self::decode($cursor);
            $snapshot = Cache::get(self::key($viewer, $token));
            if (! is_array($snapshot)) {
                throw ValidationException::withMessages(['cursor' => 'O feed foi atualizado. Recarregue para ver as novidades.']);
            }
        }

        $slice = array_slice($snapshot, $offset, FeedCards::PAGE);
        $events = FeedEvent::query()->whereIn('id', collect($slice)->flatMap(fn ($card) => $card['events']))->get()->keyBy('id');
        $allowed = FeedCards::visible($viewer, $events->values());
        $cards = [];
        foreach ($slice as $card) {
            $kept = FeedCards::allowed(collect($card['events'])->map(fn (int $id) => $events->get($id))->filter(), $allowed);
            if ($kept !== []) {
                $cards[] = ['newest' => $kept[0], 'events' => $kept, 'reason' => $card['reason']];
            }
        }
        $next = $offset + FeedCards::PAGE < count($snapshot) ? self::encode($token, $offset + FeedCards::PAGE) : null;

        return ['data' => $this->cards->present($cards, $viewer, $request, $allowed), 'meta' => ['next_cursor' => $next]];
    }

    /**
     * Lista ordenada (até SNAPSHOT cartões) com os ids dos eventos de cada cartão e o motivo.
     *
     * @return list<array{events: list<int>, reason: string}>
     */
    public function build(User $viewer): array
    {
        $since = now()->subDays(self::DAYS);
        $following = $viewer->following()->pluck('users.id')->all();
        $recent = fn ($query) => $query->where('feed_events.occurred_at', '>=', $since)->orderByDesc('feed_events.occurred_at')->orderByDesc('feed_events.id');
        $followed = $recent(FeedCards::candidates($viewer, $following))->limit(self::FOLLOWED_POOL)->get();
        $community = $recent(FeedEvent::query()->where('kind', 'reviewed')->where('user_id', '!=', $viewer->id)->whereNotIn('user_id', $following))
            ->limit(self::COMMUNITY_POOL)->get();
        $public = self::publicReviews($community);
        $community = $community->filter(fn (FeedEvent $event) => isset($public[$event->subject_type.':'.$event->subject_id]));

        $events = $followed->concat($community)->sortByDesc(fn (FeedEvent $event) => [$event->occurred_at->getTimestamp(), $event->id])->values();
        $events = FeedCards::allowed($events, FeedCards::visible($viewer, $events));
        $cards = FeedCards::group($events);
        if ($cards === []) {
            return [];
        }

        $scored = $this->score($viewer, $cards, $following);

        return collect(self::vary($scored))->take(self::SNAPSHOT)
            ->map(fn (array $card) => ['events' => collect($card['events'])->pluck('id')->all(), 'reason' => $card['reason']])->all();
    }

    /**
     * @param  list<array{newest: FeedEvent, events: list<FeedEvent>}>  $cards
     * @param  list<int>  $following
     * @return list<array{newest: FeedEvent, events: list<FeedEvent>, points: float, reason: string, title: string}>
     */
    private function score(User $viewer, array $cards, array $following): array
    {
        $authors = collect($cards)->map(fn ($card) => $card['newest']->user_id)->unique()->values()->all();
        $followed = array_flip($following);
        $mutual = array_flip(DB::table('follows')->where('following_id', $viewer->id)->whereIn('follower_id', $authors)->pluck('follower_id')->all());
        $close = array_flip(DB::table('close_friend_memberships')->where('owner_id', $viewer->id)->whereNotNull('accepted_at')->whereIn('member_id', $authors)->pluck('member_id')->all());
        $taste = $this->taste->percents($viewer, $authors);
        $reactions = self::reactions(collect($cards)->flatMap(fn ($card) => $card['events']));

        return collect($cards)->map(function (array $card) use ($followed, $mutual, $close, $taste, $reactions): array {
            $user = $card['newest']->user_id;
            $proximity = isset($followed[$user]) ? 1 + (isset($mutual[$user]) ? 0.5 : 0) + (isset($close[$user]) ? 0.5 : 0) : 0;
            $match = $taste[$user] ?? null;
            $affinity = $match === null ? 0 : max(0, min(1, ($match - 50) / 50));
            $buzz = collect($card['events'])->map(fn (FeedEvent $event) => $reactions[$event->subject_type.':'.$event->subject_id] ?? 0)->max();
            $hours = max(0, $card['newest']->occurred_at->diffInSeconds(now(), true) / 3600);
            $points = 0.5 ** ($hours / self::HALF_LIFE_HOURS) * (1 + 2 * $proximity + 1.5 * $affinity + log(1 + $buzz));
            $reason = $proximity > 0 ? 'following' : ($affinity >= 0.4 ? 'taste' : ($buzz >= 3 ? 'trending' : 'community'));
            $first = $card['newest'];

            return $card + [
                'points' => $points,
                'reason' => $reason,
                'title' => $first->franchise_id ? 'f'.$first->franchise_id : ($first->character_id ? 'c'.$first->character_id : 'e'.$first->id),
            ];
        })->sort(fn ($a, $b) => [$b['points'], $b['newest']->occurred_at->getTimestamp()] <=> [$a['points'], $a['newest']->occurred_at->getTimestamp()])->values()->all();
    }

    /**
     * Ordem final: o cartão de mais pontos que respeita os limites da janela de 20; se nenhum
     * respeita, o de mais pontos.
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<array<string, mixed>>
     */
    public static function vary(array $cards): array
    {
        $result = [];
        while ($cards !== [] && count($result) < self::SNAPSHOT) {
            $window = array_slice($result, intdiv(count($result), FeedCards::PAGE) * FeedCards::PAGE);
            $people = collect($window)->countBy(fn ($card) => $card['newest']->user_id);
            $titles = collect($window)->countBy('title');
            $pick = 0;
            foreach ($cards as $index => $card) {
                if (($people[$card['newest']->user_id] ?? 0) < self::PER_PERSON && ($titles[$card['title']] ?? 0) < self::PER_TITLE) {
                    $pick = $index;
                    break;
                }
            }
            $result[] = $cards[$pick];
            array_splice($cards, $pick, 1);
        }

        return $result;
    }

    /**
     * Entradas (tipo:id) com entrada e resenha atual públicas, de perfil público: o que pode
     * aparecer para quem não segue a pessoa.
     *
     * @param  Collection<int, FeedEvent>  $events
     * @return array<string, true>
     */
    private static function publicReviews(Collection $events): array
    {
        $models = ['franchise' => FranchiseList::class, 'season' => AnimeList::class, 'character' => CharacterList::class];
        $public = [];
        foreach ($events->groupBy('subject_type') as $type => $group) {
            if (! isset($models[$type])) {
                continue;
            }
            $query = $models[$type]::query()->whereIn('id', $group->pluck('subject_id')->unique())
                ->whereHas('currentReview', fn ($reviews) => $reviews->where('visibility', 'public'));
            $query = $type === 'season'
                ? $query->whereHas('franchiseList', fn ($lists) => $lists->where('visibility', 'public'))
                : $query->where('visibility', 'public');
            foreach ($query->pluck('id') as $id) {
                $public["{$type}:{$id}"] = true;
            }
        }

        return $public;
    }

    /**
     * Curtidas + 2 × comentários da resenha atual de cada entrada (tipo:id).
     *
     * @param  Collection<int, FeedEvent>  $events
     * @return array<string, float>
     */
    private static function reactions(Collection $events): array
    {
        $columns = [
            'franchise' => ['franchise_list_id', 'current_franchise_review_id', 'franchise_list_review_id'],
            'season' => ['anime_list_id', 'current_anime_review_id', 'anime_list_review_id'],
            'character' => ['character_list_id', 'current_character_review_id', 'character_list_review_id'],
        ];
        $result = [];
        foreach ($events->groupBy('subject_type') as $type => $group) {
            if (! isset($columns[$type])) {
                continue;
            }
            [$entry, $current, $review] = $columns[$type];
            $reviews = DB::table('review_publications')->whereIn($entry, $group->pluck('subject_id')->unique())->whereNotNull($current)->pluck($entry, $current);
            if ($reviews->isEmpty()) {
                continue;
            }
            $likes = DB::table('review_interactions')->where('kind', 'like')->whereIn($review, $reviews->keys())->groupBy($review)->selectRaw("{$review} AS id, COUNT(*) AS n")->pluck('n', 'id');
            $comments = DB::table('review_comments')->whereNull('hidden_at')->whereIn($review, $reviews->keys())->groupBy($review)->selectRaw("{$review} AS id, COUNT(*) AS n")->pluck('n', 'id');
            foreach ($reviews as $reviewId => $entryId) {
                $result["{$type}:{$entryId}"] = (float) ($likes[$reviewId] ?? 0) + 2 * (float) ($comments[$reviewId] ?? 0);
            }
        }

        return $result;
    }

    private static function key(User $viewer, string $token): string
    {
        return "feed:for-you:{$viewer->id}:{$token}";
    }

    private static function encode(string $token, int $offset): string
    {
        return "{$token}.{$offset}";
    }

    /** @return array{0: string, 1: int} */
    private static function decode(string $cursor): array
    {
        if (! preg_match('/^([A-Za-z0-9]{20})\.(\d{1,4})$/', $cursor, $match)) {
            throw ValidationException::withMessages(['cursor' => 'Cursor inválido. Recarregue o feed.']);
        }

        return [$match[1], (int) $match[2]];
    }
}
