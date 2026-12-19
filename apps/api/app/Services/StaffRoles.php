<?php

namespace App\Services;

use App\Models\ModerationEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Papéis da equipe (admin, editor e moderador), dados e tirados pela tela da equipe ou pelo
 * comando `users:role`. O papel `user`, de todo mundo, não passa por aqui.
 */
class StaffRoles
{
    public const ROLES = ['admin', 'editor', 'moderator'];

    /**
     * Dá o papel. Conta suspensa ou com exclusão pedida não recebe papel.
     *
     * @return bool Se a conta não tinha o papel.
     */
    public static function grant(User $target, string $role, ?User $actor = null, string $reason = 'Papel dado.'): bool
    {
        return DB::transaction(function () use ($target, $role, $actor, $reason): bool {
            $target = User::lockForUpdate()->findOrFail($target->id);
            if ($target->suspended_at !== null) {
                throw ValidationException::withMessages(['username' => 'Suspended accounts cannot receive a role.']);
            }
            if ($target->hasRole($role)) {
                return false;
            }
            $target->assignRole($role);
            self::record($actor, 'role_granted', $reason, $target, $role, false);

            return true;
        });
    }

    /**
     * Tira o papel. O site nunca fica sem nenhum admin.
     *
     * @return bool Se a conta tinha o papel.
     */
    public static function revoke(User $target, string $role, ?User $actor = null, string $reason = 'Papel retirado.'): bool
    {
        return DB::transaction(function () use ($target, $role, $actor, $reason): bool {
            $target = User::lockForUpdate()->findOrFail($target->id);
            if (! $target->hasRole($role)) {
                return false;
            }
            if ($role === 'admin' && User::role('admin')->count() === 1) {
                throw ValidationException::withMessages(['role' => 'The site needs at least one admin.']);
            }
            $target->removeRole($role);
            self::record($actor, 'role_revoked', $reason, $target, $role, true);

            return true;
        });
    }

    /** Pelo comando não há quem registrar: o histórico só guarda o que foi feito pela tela. */
    private static function record(?User $actor, string $action, string $reason, User $target, string $role, bool $before): void
    {
        if ($actor) {
            ModerationEvent::record($actor, $action, $reason, 'user', $target->id, ['role' => $role, 'has_role' => $before], ['role' => $role, 'has_role' => ! $before], $target->id);
        }
    }
}
