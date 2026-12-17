<?php

namespace App\Notifications;

use App\Models\CollectionItem;
use Illuminate\Notifications\Notification;

/**
 * Anime ou personagem novo numa coleção seguida. Quem decide se e quando sai é
 * App\Services\CollectionNotices, que já roda na fila.
 */
class CollectionItemAdded extends Notification
{
    public function __construct(public CollectionItem $item) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'action' => 'collection_item', 'actor_id' => $this->item->collection->user_id,
            'collection_id' => $this->item->collection_id, 'item_id' => $this->item->id,
            'occurred_at' => $this->item->created_at->toIso8601String(),
        ];
    }
}
