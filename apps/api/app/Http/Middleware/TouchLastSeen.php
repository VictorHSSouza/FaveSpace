<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/** Última atividade da conta, gravada no máximo a cada 5 minutos para não escrever a cada pedido. */
class TouchLastSeen
{
    public const INTERVAL_MINUTES = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ($user->last_seen_at === null || $user->last_seen_at->lt(now()->subMinutes(self::INTERVAL_MINUTES))) && self::hasColumn()) {
            $now = now();
            // Direto na tabela: não mexe em `updated_at` nem dispara eventos do model.
            DB::table('users')->where('id', $user->id)->update(['last_seen_at' => $now]);
            $user->setRawAttributes([...$user->getAttributes(), 'last_seen_at' => $now], true);
        }

        return $next($request);
    }

    /** Banco ainda sem a migration (no meio de um deploy): não grava nada. Só é conferido quando há o que gravar. */
    private static function hasColumn(): bool
    {
        return Schema::hasColumn('users', 'last_seen_at');
    }
}
