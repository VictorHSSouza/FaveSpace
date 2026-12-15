<?php

namespace App\Services;

use App\Models\ReviewComment;
use App\Models\User;
use App\Notifications\ReviewActivity;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Pessoas marcadas em comentários de resenha. O texto guarda `<@id>`; a interface mostra
 * "@Nome" com o nome atual. Quem não está mais ativo, ou tem bloqueio com quem lê, aparece
 * sem nome e sem link.
 */
class ReviewMentions
{
    public const MAX = 5;

    private const PATTERN = '/<@(\d{1,19})>/';

    /** @return list<int> IDs marcados, sem repetir, na ordem do texto. */
    public static function ids(?string $body): array
    {
        preg_match_all(self::PATTERN, (string) $body, $matches);

        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    public static function validate(string $body): void
    {
        if (count(self::ids($body)) > self::MAX) {
            throw ValidationException::withMessages(['body' => 'Marque no máximo '.self::MAX.' pessoas por comentário.']);
        }
    }

    /**
     * Carrega `mentionedUsers` nos comentários, com uma só consulta para a página.
     *
     * @param  iterable<ReviewComment>  $comments
     */
    public static function load(iterable $comments, User $viewer): void
    {
        $comments = collect($comments);
        $ids = $comments->flatMap(fn (ReviewComment $comment) => self::ids($comment->body))->unique()->values();
        $people = self::people($ids->all(), $viewer);
        foreach ($comments as $comment) {
            $comment->setRelation('mentionedUsers', new Collection(array_values(array_filter(
                array_map(fn (int $id) => $people->get($id), self::ids($comment->body))
            ))));
        }
    }

    /** O texto com "@Nome" no lugar das marcações (avisos e textos salvos). */
    public static function plain(?string $body, ?User $viewer = null): string
    {
        $body = (string) $body;
        $ids = self::ids($body);
        if ($ids === []) {
            return $body;
        }
        $people = $viewer ? self::people($ids, $viewer) : User::active()->whereKey($ids)->get(['id', 'name'])->keyBy('id');

        return preg_replace_callback(self::PATTERN, fn ($match) => '@'.($people->get((int) $match[1])?->name ?? 'alguém'), $body);
    }

    /**
     * Avisa quem foi marcado. `ReviewActivity` ainda confere, no envio, se a pessoa pode ler a
     * resenha e o comentário e se não há bloqueio.
     *
     * @param  list<int>  $skip  quem já recebe outro aviso deste comentário
     */
    public static function notify(User $actor, string $kind, int $reviewId, ReviewComment $comment, array $ids, array $skip = []): void
    {
        $ids = array_diff($ids, [$actor->id], $skip);
        if ($ids === []) {
            return;
        }
        foreach (User::active()->whereKey($ids)->get() as $person) {
            $person->notify(new ReviewActivity($kind, $reviewId, $actor->id, 'mention', $comment->id));
        }
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private static function people(array $ids, User $viewer): \Illuminate\Support\Collection
    {
        if ($ids === []) {
            return collect();
        }

        return User::active()->whereKey($ids)->whereNotIn('users.id', $viewer->blockedUserIds())
            ->get(['id', 'name', 'username', 'avatar'])->keyBy('id');
    }
}
