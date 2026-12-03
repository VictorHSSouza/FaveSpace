<?php

namespace App\Models\Concerns;

use App\Models\AnimeListStatus;

/**
 * Guarda quando a pessoa começou e quando concluiu um item da biblioteca, a partir das
 * mudanças de status. Sair de "Completed" apaga a data de conclusão; voltar a concluir
 * grava a nova data. A coluna started_at só é usada se a tabela tiver uma. Datas que a
 * própria pessoa informou no mesmo salvamento são mantidas.
 */
trait TracksWatchDates
{
    protected static function bootTracksWatchDates(): void
    {
        static::saving(function (self $item): void {
            if (! $item->isDirty('status_id')) {
                return;
            }
            $status = $item->status_id ? AnimeListStatus::query()->whereKey($item->status_id)->value('status') : null;
            // Uma data enviada junto com a mudança de status vale mais que o "agora".
            if ($status === 'Completed') {
                if (! ($item->isDirty('completed_at') && $item->completed_at !== null)) {
                    $item->completed_at = now();
                }
            } elseif ($item->completed_at !== null) {
                $item->completed_at = null;
            }
            if ($item->tracksStartDate() && $item->started_at === null && in_array($status, ['Watching', 'Completed'], true)) {
                $item->started_at = now();
            }
        });
    }

    protected function tracksStartDate(): bool
    {
        return false;
    }
}
