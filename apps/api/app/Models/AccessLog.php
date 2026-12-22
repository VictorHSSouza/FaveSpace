<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Entradas, saídas, falhas e trocas de senha, com IP e navegador resumido. Apagado depois de 6 meses
 * (`model:prune`, todo dia), como pede o Marco Civil (art. 15). Só admin vê.
 */
class AccessLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const RETENTION_MONTHS = 6;

    public const EVENTS = [
        'registered', 'registered_google', 'login', 'login_google', 'login_failed', 'logout', 'logout_all',
        'password_changed', 'password_created', 'password_reset', 'email_changed', 'google_linked', 'google_unlinked',
        'sessions_revoked',
    ];

    protected $fillable = ['user_id', 'event', 'ip', 'agent'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public static function record(Request $request, ?User $user, string $event): self
    {
        return self::create([
            'user_id' => $user?->id,
            'event' => $event,
            'ip' => $request->ip(),
            'agent' => self::summarize($request->userAgent()),
        ]);
    }

    /** Só o navegador e o sistema ("Chrome · Windows"): o texto inteiro não é guardado. */
    public static function summarize(?string $agent): ?string
    {
        if ($agent === null || trim($agent) === '') {
            return null;
        }
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'CrOS') => 'ChromeOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };
        $summary = implode(' · ', array_filter([$browser, $system]));

        return $summary !== '' ? $summary : 'Outro';
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
