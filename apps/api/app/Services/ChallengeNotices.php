<?php

namespace App\Services;

use App\Models\Challenge;
use App\Models\ChallengeEntry;
use App\Models\Character;
use App\Models\SocialNotification;
use App\Models\User;
use App\Notifications\ChallengeNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Avisos de desafio. Cada desafio guarda a data do aviso que já saiu (announced_at, reminded_at,
 * results_notified_at), marcada antes de enviar: duas rodadas ao mesmo tempo não avisam duas vezes.
 */
class ChallengeNotices
{
    /** Quantas pessoas recebem por vez, para a memória não crescer com o número de contas. */
    private const CHUNK = 200;

    /**
     * Desafios que começaram a valer desde a última rodada, num aviso só por pessoa. Quem criou ou
     * sugeriu todos eles não precisa saber.
     */
    public function announce(): int
    {
        $challenges = $this->claim(
            Challenge::query()->where('status', 'active')->whereNull('announced_at')
                ->where(fn ($started) => $started->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($open) => $open->whereNull('ends_at')->orWhere('ends_at', '>', now())),
            'announced_at',
        )->sortBy([['featured', 'desc'], ['id', 'asc']])->values();
        if ($challenges->isEmpty()) {
            return 0;
        }
        $ids = $challenges->pluck('id')->all();
        $authors = $challenges->map(fn (Challenge $challenge) => $challenge->suggested_by ?? $challenge->created_by)->unique();
        $only = $authors->count() === 1 ? $authors->first() : null;

        return $this->send(
            User::query()->active()->when($only, fn ($users) => $users->whereKeyNot($only)),
            new ChallengeNotice('opened', $ids[0], ['challenge_ids' => $ids]),
        );
    }

    /** Falta um dia: só para quem já votou em outro desafio e ainda não votou neste. */
    public function remindEnding(): int
    {
        $challenges = $this->claim(
            Challenge::query()->where('status', 'active')->whereNull('reminded_at')
                ->where('ends_at', '>', now())->where('ends_at', '<=', now()->addDay())
                ->where(fn ($started) => $started->whereNull('starts_at')->orWhere('starts_at', '<=', now())),
            'reminded_at',
        );
        $sent = 0;
        foreach ($challenges as $challenge) {
            $sent += $this->send(
                User::query()->active()
                    ->whereIn('id', ChallengeEntry::query()->select('user_id'))
                    ->whereNotIn('id', ChallengeEntry::query()->where('challenge_id', $challenge->id)->select('user_id')),
                new ChallengeNotice('ending', $challenge->id),
            );
        }

        return $sent;
    }

    /** O desafio acabou: quem votou fica sabendo o 1º lugar e onde ficou o 1º que escolheu. */
    public function sendResults(): int
    {
        $challenges = $this->claim(
            Challenge::query()->whereNull('results_notified_at')
                ->where(fn ($ended) => $ended->where('status', 'closed')
                    ->orWhere(fn ($expired) => $expired->where('status', 'active')->where('ends_at', '<=', now()))),
            'results_notified_at',
        );
        $sent = 0;
        foreach ($challenges as $challenge) {
            $ranks = $this->ranks($challenge);
            $winner = $ranks->keys()->first();
            $entries = ChallengeEntry::query()->where('challenge_id', $challenge->id)
                ->whereHas('user', fn ($users) => $users->active())
                ->with(['user', 'picks' => fn ($picks) => $picks->where('position', 1)])
                ->get();
            foreach ($entries as $entry) {
                $mine = $entry->picks->first()?->group_key;
                $entry->user->notify(new ChallengeNotice('results', $challenge->id, [
                    'winner' => $winner,
                    'rank' => $mine !== null ? ($ranks[$mine] ?? null) : null,
                ]));
                $sent++;
            }
        }

        return $sent;
    }

    /** Resposta à sugestão: avisa quem sugeriu quando a moderação aprova ou recusa. */
    public function reviewed(Challenge $challenge, string $previous): void
    {
        // Uma sugestão recusada ainda pode ser aprovada depois.
        $action = match (true) {
            $challenge->status === 'active' && in_array($previous, ['suggested', 'rejected'], true) => 'approved',
            $challenge->status === 'rejected' && $previous === 'suggested' => 'rejected',
            default => null,
        };
        $author = $challenge->suggested_by ? User::query()->active()->find($challenge->suggested_by) : null;
        if ($action && $author) {
            $reason = $action === 'rejected' ? $challenge->rejection_reason : null;
            $author->notify(new ChallengeNotice($action, $challenge->id, $reason ? ['reason' => $reason] : []));
        }
    }

    /**
     * O desafio e o 1º lugar de cada aviso, para a interface e para o aparelho.
     *
     * @param  Collection<int, SocialNotification>  $items
     * @return array<string, array<string, mixed>>
     */
    public static function summaries(Collection $items): array
    {
        $items = $items->filter(fn (SocialNotification $item) => str_starts_with((string) $item->social_kind, 'challenge_'));
        if ($items->isEmpty()) {
            return [];
        }
        $challenges = Challenge::query()->whereKey($items->pluck('challenge_id')->filter()->unique()->all())->get(['id', 'slug', 'title'])->keyBy('id');
        $winners = $items->pluck('data.winner')->filter();
        $names = $winners->isEmpty() ? collect() : Character::query()
            ->whereKey($winners->flatMap(fn (string $key) => explode('-', $key))->map('intval')->unique()->all())->pluck('name', 'id');

        return $items->filter(fn (SocialNotification $item) => $challenges->has($item->challenge_id))
            ->mapWithKeys(fn (SocialNotification $item) => [$item->id => [
                'slug' => $challenges[$item->challenge_id]->slug,
                'title' => $challenges[$item->challenge_id]->title,
                'more' => max(0, count($item->data['challenge_ids'] ?? []) - 1),
                'winner' => isset($item->data['winner'])
                    ? collect(explode('-', $item->data['winner']))->map(fn ($id) => $names[(int) $id] ?? null)->filter()->values()->all()
                    : [],
                'rank' => $item->data['rank'] ?? null,
                'reason' => $item->data['reason'] ?? null,
            ]])->all();
    }

    /**
     * Marca a data nos desafios que ainda não a têm e devolve só os que esta rodada marcou.
     *
     * @param  Builder<Challenge>  $query
     * @return Collection<int, Challenge>
     */
    private function claim(Builder $query, string $column): Collection
    {
        $now = now();
        $claimed = $query->pluck('id')->filter(fn (int $id) => Challenge::query()->whereKey($id)->whereNull($column)->update([$column => $now]) === 1);

        return Challenge::query()->whereKey($claimed->all())->get()->toBase();
    }

    /** Envia aos poucos e devolve quantas pessoas receberam. */
    private function send(Builder $users, ChallengeNotice $notice): int
    {
        $sent = 0;
        $users->chunkById(self::CHUNK, function ($chunk) use ($notice, &$sent): void {
            Notification::send($chunk, $notice);
            $sent += $chunk->count();
        });

        return $sent;
    }

    /**
     * Posição final de cada grupo de personagens, na ordem do ranking do desafio.
     *
     * @return Collection<string, int>
     */
    private function ranks(Challenge $challenge): Collection
    {
        $entries = ChallengeEntry::query()->where('challenge_id', $challenge->id)
            ->whereHas('user', fn ($users) => $users->active())->select('id');

        return ChallengeService::rankedGroups($entries)->pluck('group_key')->values()->mapWithKeys(fn (string $key, int $index) => [$key => $index + 1]);
    }
}
