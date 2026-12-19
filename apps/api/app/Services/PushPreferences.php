<?php

namespace App\Services;

use App\Models\User;

/** O que cada pessoa quer receber no aparelho. O banco guarda só o que ela mudou. */
class PushPreferences
{
    public const DEFAULTS = [
        'messages' => true,
        'message_requests' => true,
        'comments' => true,
        'follows' => true,
        // Só de quem a pessoa ligou o sininho no perfil.
        'activity' => true,
        'premieres' => true,
        'collections' => true,
        'challenges' => true,
        'quotes' => true,
        // Uma vez por semana; no site, chega sempre.
        'weekly_summary' => false,
        // Só as que dependem de outras pessoas; as outras aparecem na hora, no site.
        'achievements' => true,
        'reactions' => false,
        // Na tela bloqueada, troca "Ana enviou uma mensagem" por "Você tem uma mensagem nova".
        'hide_names' => false,
    ];

    /** @return array<string, bool> */
    public static function for(User $user): array
    {
        $saved = array_intersect_key($user->push_preferences ?? [], self::DEFAULTS);

        return [...self::DEFAULTS, ...array_map(fn ($value) => (bool) $value, $saved)];
    }

    /** @param  array<string, bool>  $changes */
    public static function update(User $user, array $changes): void
    {
        $changes = array_intersect_key($changes, self::DEFAULTS);
        $user->forceFill(['push_preferences' => [...($user->push_preferences ?? []), ...$changes]])->save();
    }
}
