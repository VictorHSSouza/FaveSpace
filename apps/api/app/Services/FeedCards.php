<?php

namespace App\Services;

use App\Http\Resources\FeedItemResource;
use App\Models\AnimeList;
use App\Models\ChallengeEntry;
use App\Models\CharacterList;
use App\Models\FeedEvent;
use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Cartões do feed montados a partir de App\Models\FeedEvent.
 *
 * - Só entram eventos cuja entrada o leitor pode ver agora, conferido só nos eventos lidos (privacidade, bloqueio nos dois
 *   sentidos, conta suspensa, conteúdo adulto); resenha só com a versão atual visível.
 * - Eventos da mesma pessoa a até 6 horas do mais recente do cartão viram um cartão só; os do
 *   mesmo item (nota, conclusão, resenha) viram um item com vários `kinds`. Desafio é sempre
 *   um cartão próprio.
 * - O cursor aponta o último evento usado: a página seguinte começa no próximo, então nenhum
 *   evento aparece duas vezes, mesmo com eventos novos chegando no meio da leitura.
 * - Na página, no máximo 3 cartões seguidos da mesma pessoa; o seguinte desce.
 */
class FeedCards
{
    public const PAGE = 20;

    public const BATCH = 200;

    /** Lotes lidos por página antes de devolver o que achou (com cursor para continuar). */
    public const MAX_BATCHES = 4;

    public const GROUP_HOURS = 6;

    public const MAX_ITEMS = 6;

    public const MAX_RUN = 3;

    /** @return array{data: list<array<string, mixed>>, meta: array{next_cursor: string|null}} */
    public function following(User $viewer, ?string $cursor, Request $request): array
    {
        $authors = $viewer->following()->select('users.id');

        return $this->page(self::candidates($viewer, $authors), $viewer, $cursor, $request);
    }

    /**
     * Eventos de quem está em `$authors` (subconsulta de ids), sem os do próprio leitor. Quem
     * pode ver cada um é conferido depois, só nos eventos da página (`visible`).
     *
     * @param  Builder<User>|\Illuminate\Database\Query\Builder  $authors
     */
    public static function candidates(User $viewer, $authors): Builder
    {
        return FeedEvent::query()->whereIn('feed_events.user_id', $authors)->where('feed_events.user_id', '!=', $viewer->id);
    }

    /**
     * Dos eventos dados, os que o leitor pode ver agora: a entrada visível (privacidade,
     * bloqueios, conta suspensa, conteúdo adulto) e, para resenha, a versão atual visível.
     *
     * @param  Collection<int, FeedEvent>  $events
     * @return array<string, true> chaves "tipo:id" e "tipo:id:reviewed"
     */
    public static function visible(User $viewer, Collection $events): array
    {
        $entries = [
            'franchise' => fn () => FranchiseList::visibleTo($viewer),
            'season' => fn () => AnimeList::query()->whereHas('franchiseList', fn ($lists) => $lists->visibleTo($viewer)),
            'character' => fn () => CharacterList::visibleTo($viewer),
            'challenge' => fn () => ChallengeEntry::visibleTo($viewer),
        ];
        $allowed = [];
        foreach ($events->groupBy('subject_type') as $type => $group) {
            if (! isset($entries[$type])) {
                continue;
            }
            $table = $entries[$type]()->getModel()->getTable();
            $ids = $group->pluck('subject_id')->unique()->values();
            foreach ($entries[$type]()->whereIn("{$table}.id", $ids)->pluck("{$table}.id") as $id) {
                $allowed["{$type}:{$id}"] = true;
            }
            // A resenha atual de todas as entradas: decide o evento de resenha e se o cartão mostra o texto.
            if ($type !== 'challenge') {
                $query = $entries[$type]()->whereIn("{$table}.id", $ids)->whereHas('currentReview', fn ($reviews) => $reviews->visibleTo($viewer));
                foreach ($query->pluck("{$table}.id") as $id) {
                    $allowed["{$type}:{$id}:reviewed"] = true;
                }
            }
        }

        return $allowed;
    }

    /** @return array{data: list<array<string, mixed>>, meta: array{next_cursor: string|null}} */
    public function page(Builder $candidates, User $viewer, ?string $cursor, Request $request): array
    {
        $after = self::decode($cursor);
        $cards = [];
        $open = [];
        $last = null;
        $more = false;
        $reviews = [];
        // Lotes de eventos em ordem; os que o leitor não pode ver são pulados (e o cursor passa por eles).
        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $rows = (clone $candidates)->select('feed_events.*')
                ->when($after, fn (Builder $events) => $events->where(fn (Builder $events) => $events->where('feed_events.occurred_at', '<', $after[0])
                    ->orWhere(fn (Builder $events) => $events->where('feed_events.occurred_at', $after[0])->where('feed_events.id', '<', $after[1]))))
                ->orderByDesc('feed_events.occurred_at')->orderByDesc('feed_events.id')->limit(self::BATCH)->get();
            $allowed = self::visible($viewer, $rows);
            $reviews += $allowed;
            $more = $rows->count() === self::BATCH;
            foreach ($rows as $event) {
                $key = $event->subject_type.':'.$event->subject_id;
                if (! isset($allowed[$key]) || ($event->kind === 'reviewed' && ! isset($allowed[$key.':reviewed']))) {
                    $last = $event;

                    continue;
                }
                $index = $event->kind === 'challenge' ? null : ($open[$event->user_id] ?? null);
                if ($index !== null && self::joins($cards[$index], $event)) {
                    $cards[$index]['events'][] = $event;
                } else {
                    if (count($cards) === self::PAGE) {
                        $more = true;
                        break 2;
                    }
                    $cards[] = ['newest' => $event, 'events' => [$event]];
                    if ($event->kind !== 'challenge') {
                        $open[$event->user_id] = count($cards) - 1;
                    }
                }
                $last = $event;
            }
            if (! $more || ! $last) {
                break;
            }
            $after = [$last->occurred_at->format('Y-m-d H:i:s'), $last->id];
        }
        $next = $last && $more ? self::encode($last) : null;

        return ['data' => $this->present(self::spread($cards), $viewer, $request, $reviews), 'meta' => ['next_cursor' => $next]];
    }

    /** O evento entra no cartão aberto da mesma pessoa se está a até GROUP_HOURS do mais recente dele. */
    private static function joins(array $card, FeedEvent $event): bool
    {
        return $card['newest']->occurred_at->diffInSeconds($event->occurred_at, true) <= self::GROUP_HOURS * 3600;
    }

    /**
     * Agrupa eventos já em ordem (mais recente primeiro) em cartões, com as mesmas regras da página.
     *
     * @param  iterable<FeedEvent>  $events
     * @return list<array{newest: FeedEvent, events: list<FeedEvent>}>
     */
    public static function group(iterable $events): array
    {
        $cards = [];
        $open = [];
        foreach ($events as $event) {
            $index = $event->kind === 'challenge' ? null : ($open[$event->user_id] ?? null);
            if ($index !== null && self::joins($cards[$index], $event)) {
                $cards[$index]['events'][] = $event;

                continue;
            }
            $cards[] = ['newest' => $event, 'events' => [$event]];
            if ($event->kind !== 'challenge') {
                $open[$event->user_id] = count($cards) - 1;
            }
        }

        return $cards;
    }

    /**
     * Só os eventos que `visible` deixou passar.
     *
     * @param  iterable<FeedEvent>  $events
     * @param  array<string, true>  $allowed
     * @return list<FeedEvent>
     */
    public static function allowed(iterable $events, array $allowed): array
    {
        $kept = [];
        foreach ($events as $event) {
            $key = $event->subject_type.':'.$event->subject_id;
            if (isset($allowed[$key]) && ($event->kind !== 'reviewed' || isset($allowed[$key.':reviewed']))) {
                $kept[] = $event;
            }
        }

        return $kept;
    }

    /**
     * No máximo MAX_RUN cartões seguidos da mesma pessoa: o próximo dela desce até depois do
     * primeiro cartão de outra pessoa.
     *
     * @param  list<array{newest: FeedEvent, events: list<FeedEvent>}>  $cards
     * @return list<array{newest: FeedEvent, events: list<FeedEvent>}>
     */
    public static function spread(array $cards): array
    {
        $result = [];
        while ($cards !== []) {
            $run = array_slice($result, -self::MAX_RUN);
            $user = $cards[0]['newest']->user_id;
            $blocked = count($run) === self::MAX_RUN && collect($run)->every(fn ($card) => $card['newest']->user_id === $user);
            $pick = 0;
            if ($blocked) {
                foreach ($cards as $index => $card) {
                    if ($card['newest']->user_id !== $user) {
                        $pick = $index;
                        break;
                    }
                }
            }
            $result[] = $cards[$pick];
            array_splice($cards, $pick, 1);
        }

        return $result;
    }

    /**
     * @param  list<array{newest: FeedEvent, events: list<FeedEvent>}>  $cards
     * @param  array<string, true>  $allowed  resultado de `visible` (resenhas que o leitor pode ver)
     * @return list<array<string, mixed>>
     */
    public function present(array $cards, User $viewer, Request $request, array $allowed): array
    {
        $items = collect($cards)->map(fn ($card) => collect($card['events'])->groupBy(fn (FeedEvent $event) => $event->subject_type.':'.$event->subject_id)
            ->map(fn (Collection $events) => $events->values())->values());
        $ids = $items->flatten(1)->map(fn (Collection $events) => $events[0])->groupBy('subject_type')
            ->map(fn (Collection $events) => $events->pluck('subject_id')->unique()->values()->all())->all();
        $models = self::loadEntries($viewer, $ids, $allowed);
        $users = User::query()->whereIn('id', collect($cards)->map(fn ($card) => $card['newest']->user_id)->unique())->get(['id', 'name', 'username', 'avatar'])->keyBy('id');

        return collect($cards)->map(function (array $card, int $index) use ($items, $models, $users, $request): ?array {
            $present = $items[$index]->map(function (Collection $events) use ($models, $request): ?array {
                $model = $models[$events[0]->subject_type][$events[0]->subject_id] ?? null;

                return $model ? [
                    'kinds' => $events->pluck('kind')->unique()->values()->all(),
                    'score' => $events->firstWhere('kind', 'scored')?->score,
                    'occurred_at' => $events[0]->occurred_at,
                    'entry' => (new FeedItemResource($model))->resolve($request),
                ] : null;
            })->filter()->values();
            $user = $users[$card['newest']->user_id] ?? null;
            if ($present->isEmpty() || ! $user) {
                return null;
            }

            return [
                'key' => 'e'.$card['newest']->id,
                'type' => $present->count() > 1 ? 'group' : 'single',
                'user' => ['id' => $user->id, 'name' => $user->name, 'username' => $user->username, 'avatar' => $user->avatar],
                'occurred_at' => $card['newest']->occurred_at,
                'kinds' => $present->flatMap(fn ($item) => $item['kinds'])->unique()->values()->all(),
                'reason' => $card['reason'] ?? null,
                'items_total' => $present->count(),
                'items' => $present->take(self::MAX_ITEMS)->all(),
            ];
        })->filter()->values()->all();
    }

    /**
     * Entradas com o que o cartão mostra, já com a resenha atual só se o leitor pode vê-la. Com
     * `$reviews` (de `visible`), a visibilidade da resenha já foi conferida e não se repete.
     *
     * @param  array<string, list<int>>  $ids  por tipo (franchise, season, character, challenge)
     * @param  array<string, true>|null  $reviews
     * @return array<string, Collection<int, Model>>
     */
    public static function loadEntries(User $viewer, array $ids, ?array $reviews = null): array
    {
        $review = fn ($query) => ($reviews === null ? $query->visibleTo($viewer) : $query->whereNull($query->getModel()->qualifyColumn('hidden_at')))
            ->withInteractionCounts($viewer)->withSavedState($viewer);

        // Só consulta os tipos pedidos (a tela da resenha pede um item só).
        $query = fn (string $type, \Closure $load) => empty($ids[$type]) ? collect() : $load($ids[$type]);
        $models = [
            'franchise' => $query('franchise', fn ($in) => FranchiseList::whereIn('id', $in)->with([
                'user', 'franchise.representative.images', 'status', 'currentReview' => $review,
            ])->withPublicFavoriteState($viewer)->withAvg('seasons', 'score')->get()->keyBy('id')),
            'character' => $query('character', fn ($in) => CharacterList::whereIn('id', $in)->with([
                'user', 'character' => fn ($characters) => $characters->withImage(), 'currentReview' => $review,
            ])->get()->keyBy('id')),
            'season' => $query('season', fn ($in) => AnimeList::whereIn('id', $in)->with([
                'franchiseList.user', 'franchiseList.franchise.representative.images', 'anime.images', 'status', 'currentReview' => $review,
            ])->get()->keyBy('id')),
            'challenge' => $query('challenge', fn ($in) => ChallengeEntry::whereIn('id', $in)->with([
                'user', 'challenge', 'picks.characters' => fn ($characters) => $characters->withImage()->withOrigin(),
            ])->get()->keyBy('id')),
        ];
        if ($reviews !== null) {
            foreach (['franchise', 'season', 'character'] as $type) {
                foreach ($models[$type] as $id => $model) {
                    if (! isset($reviews["{$type}:{$id}:reviewed"])) {
                        $model->setRelation('currentReview', null);
                    }
                }
            }
        }

        return $models;
    }

    private static function encode(FeedEvent $event): string
    {
        return rtrim(strtr(base64_encode($event->occurred_at->format('Y-m-d H:i:s').'|'.$event->id), '+/', '-_'), '=');
    }

    /** @return array{0: string, 1: int}|null */
    private static function decode(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }
        $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($raw === false || ! preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\|(\d{1,19})$/', $raw, $match)) {
            throw ValidationException::withMessages(['cursor' => 'Cursor inválido. Recarregue o feed.']);
        }

        return [Carbon::parse($match[1])->format('Y-m-d H:i:s'), (int) $match[2]];
    }
}
