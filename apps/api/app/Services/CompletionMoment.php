<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Quando a pessoa concluiu: só o dia ("2026-12-28") ou o instante, com o fuso de quem enviou
 * ("2026-12-28T21:40:00-04:00"). A coluna é uma só, no fuso da aplicação: o dia sem hora fica no
 * primeiro segundo do dia, e é assim que se sabe que a hora não foi informada.
 */
final class CompletionMoment
{
    /** Relógio adiantado de quem envia: até aqui, o instante vale como "agora". */
    private const CLOCK_SKEW_MINUTES = 5;

    /** O momento informado, ou null se o texto não é um dia nem um instante com fuso. */
    public static function parse(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})(T([01]\d|2[0-3]):[0-5]\d(:[0-5]\d(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2}))?$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }
        if (! isset($parts[4])) {
            return Carbon::parse($value)->startOfDay();
        }

        $moment = Carbon::parse($value)->setTimezone(config('app.timezone'))->startOfSecond();
        if ($moment->isFuture() && $moment->lte(now()->addMinutes(self::CLOCK_SKEW_MINUTES))) {
            $moment = now()->startOfSecond();
        }

        // Meia-noite em ponto quer dizer "sem hora"; quem informou 00:00 fica um segundo depois.
        return self::hasTime($moment) ? $moment : $moment->addSecond();
    }

    public static function hasTime(\DateTimeInterface $moment): bool
    {
        $moment = Carbon::instance($moment);

        return ! $moment->equalTo($moment->copy()->startOfDay());
    }
}
