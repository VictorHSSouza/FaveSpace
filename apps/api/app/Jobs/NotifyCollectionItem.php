<?php

namespace App\Jobs;

use App\Models\CollectionItem;
use App\Services\CollectionNotices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Avisa quem segue uma coleção que ela ganhou um anime ou personagem. */
class NotifyCollectionItem implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $itemId)
    {
        $this->afterCommit();
    }

    public function handle(CollectionNotices $notices): void
    {
        // Tirado da coleção antes do aviso: não é mais novidade.
        if ($item = CollectionItem::with('collection')->find($this->itemId)) {
            $notices->notify($item);
        }
    }
}
