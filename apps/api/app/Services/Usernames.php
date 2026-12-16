<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Nome de usuário: regras, disponibilidade e troca. Os nomes são guardados em minúsculas, e
 * "Ana" e "ana" contam como o mesmo. Toda gravação de `username` passa por aqui.
 */
class Usernames
{
    /** Dias até poder trocar de novo, e dias que o nome deixado fica guardado para o dono. */
    public const CHANGE_DAYS = 30;

    private const MAX = 20;

    private const FORMAT = '/^(?=.*[a-z])[a-z0-9_]{3,20}$/D';

    private const RESERVED = [
        'admin', 'administracao', 'administrador', 'administradora', 'administrator', 'ajuda', 'api', 'contato',
        'equipe', 'help', 'mod', 'moderacao', 'moderador', 'moderadora', 'moderator', 'null', 'oficial', 'official',
        'root', 'sistema', 'staff', 'suporte', 'support', 'system', 'undefined',
    ];

    private const MESSAGES = [
        'invalid' => 'The username must have 3 to 20 letters, numbers or underscores, with at least one letter.',
        'reserved' => 'The username is reserved.',
        'taken' => 'The username has already been taken.',
    ];

    public static function normalize(string $username): string
    {
        return Str::lower(ltrim(trim($username), '@'));
    }

    /**
     * Por que o nome não pode ser usado por `$user` (ou por uma conta nova), ou null se pode.
     *
     * @return 'invalid'|'reserved'|'taken'|null
     */
    public static function problem(string $username, ?User $user = null): ?string
    {
        $username = self::normalize($username);
        if (! preg_match(self::FORMAT, $username)) {
            return 'invalid';
        }
        $plain = str_replace('_', '', $username);
        if (in_array($plain, self::RESERVED, true) || str_contains($plain, 'favespace')) {
            return 'reserved';
        }
        // Contas antes dos nomes guardados: quem está deixando o nome grava os dois juntos, e nesta
        // ordem não há um instante em que ele pareça livre.
        $taken = User::whereRaw('lower(username) = ?', [$username])->when($user, fn ($query) => $query->whereKeyNot($user->id))->exists()
            || self::holds($username)->when($user, fn ($query) => $query->where('user_id', '<>', $user->id))->exists();

        return $taken ? 'taken' : null;
    }

    /** Regra de validação para formulários. */
    public static function rule(?User $user = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($user): void {
            if (is_string($value) && $problem = self::problem($value, $user)) {
                $fail(self::MESSAGES[$problem]);
            }
        };
    }

    /** Quando a pessoa pode trocar de novo; null se já pode. */
    public static function nextChangeAt(User $user): ?CarbonImmutable
    {
        $next = $user->username_changed_at?->toImmutable()->addDays(self::CHANGE_DAYS);

        return $next?->isFuture() ? $next : null;
    }

    /**
     * Escolhe ou troca o nome. A primeira escolha não conta para o prazo. Voltar ao nome que ainda
     * está guardado é permitido, mas não libera uma nova troca antes do prazo.
     */
    public static function change(User $user, string $username): User
    {
        $name = self::normalize($username);

        return self::guard($name, $user, fn () => DB::transaction(function () use ($user, $username, $name): User {
            $user = ContentVisibility::lockOwner($user->id);
            if ($user->username === $username || $user->username === $name) {
                return $user;
            }
            if ($problem = self::problem($name, $user)) {
                throw self::error(self::MESSAGES[$problem]);
            }
            $returning = self::holds($name)->where('user_id', $user->id)->exists();
            if (! $returning && $next = self::nextChangeAt($user)) {
                throw self::error("The username can be changed again on {$next->toISOString()}.");
            }
            // Só mudar maiúsculas e minúsculas de um nome antigo não é uma troca.
            $previous = $user->username === null ? null : self::normalize($user->username);
            DB::table('username_holds')->where('username', $name)->delete();
            if ($previous !== null && $previous !== $name && ! $returning) {
                DB::table('username_holds')->updateOrInsert(
                    ['username' => $previous],
                    ['user_id' => $user->id, 'held_until' => now()->addDays(self::CHANGE_DAYS)],
                );
                $user->username_changed_at = now();
            }
            $user->username = $name;
            $user->save();

            return $user;
        }));
    }

    /** Dois pedidos ao mesmo tempo pelo mesmo nome: o banco recusa o segundo, que recebe o aviso comum. */
    public static function guard(?string $username, ?User $user, Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException $exception) {
            if ($username !== null && self::problem($username, $user) === 'taken') {
                throw self::error(self::MESSAGES['taken']);
            }
            throw $exception;
        }
    }

    /** Um nome livre a partir do nome da pessoa: "Ana Lima" vira "ana_lima" ou "ana_lima_42". */
    public static function suggest(string $name): string
    {
        $base = trim(Str::limit(Str::slug($name, '_'), self::MAX, ''), '_');
        if (self::problem($base) === null) {
            return $base;
        }
        if (! preg_match('/[a-z]/', $base) || self::problem($base) === 'reserved') {
            $base = 'otaku';
        }
        $base = rtrim(substr($base, 0, self::MAX - 7), '_');
        for ($digits = 2; $digits <= 6; $digits++) {
            for ($try = 0; $try < 3; $try++) {
                $candidate = $base.'_'.random_int(10 ** ($digits - 1), 10 ** $digits - 1);
                if (self::problem($candidate) === null) {
                    return $candidate;
                }
            }
        }

        return $base.'_'.random_int(100000, 999999);
    }

    private static function holds(string $username): Builder
    {
        return DB::table('username_holds')->where('username', $username)->where('held_until', '>', now());
    }

    private static function error(string $message): ValidationException
    {
        return ValidationException::withMessages(['username' => $message]);
    }
}
