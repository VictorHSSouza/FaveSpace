<?php

namespace App\Services;

use App\Jobs\NotifyCollectionItem;
use App\Models\Collection as ItemCollection;
use App\Models\CollectionItem;
use App\Models\SocialNotification;
use App\Models\User;
use App\Notifications\CollectionItemAdded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Avisos de coleção seguida. Cada coleção gera no máximo um aviso a cada GROUP_HOURS por pessoa;
 * o que entrar nela nesse tempo aparece somado nele. Deixar de seguir é o que desliga.
 */
class CollectionNotices
{
    /** Tempo para o dono tirar o item ou mudar a privacidade antes do aviso. */
    public const DELAY_MINUTES = 5;

    public const GROUP_HOURS = 6;

    public static function added(CollectionItem $item): void
    {
        if (DB::table('collection_follows')->where('collection_id', $item->collection_id)->exists()) {
            NotifyCollectionItem::dispatch($item->id)->delay(now()->addMinutes(self::DELAY_MINUTES));
        }
    }

    public function notify(CollectionItem $item): void
    {
        // Quem começou a seguir depois já viu o item na coleção.
        DB::table('collection_follows')->where('collection_id', $item->collection_id)
            ->where('user_id', '<>', $item->collection->user_id)->where('created_at', '<=', $item->created_at)
            ->chunkById(200, function (Collection $follows) use ($item): void {
                $readers = User::active()->whereIn('id', $follows->pluck('user_id'))->get()->keyBy('id');
                foreach ($follows as $follow) {
                    $reader = $readers->get($follow->user_id);
                    if ($reader && ItemCollection::visibleTo($reader)->whereKey($item->collection_id)->exists() && $this->claim($follow->id)) {
                        $reader->notify(new CollectionItemAdded($item));
                    }
                }
            });
    }

    /**
     * O que cada aviso mostra, conforme a coleção está agora: o item que o gerou, ou outro do mesmo
     * período se ele saiu, e quantos mais entraram. Sem item nenhum, o título fica vazio.
     *
     * @param  Collection<int, SocialNotification>  $items
     * @return array<string, array{title: string|null, title_english: string|null, more: int}> por id do aviso
     */
    public static function summaries(Collection $items): array
    {
        $notices = $items->where('social_kind', 'collection_item')->filter(fn (SocialNotification $item) => isset($item->data['occurred_at']) && $item->collection_id !== null);
        if ($notices->isEmpty()) {
            return [];
        }
        $window = fn (SocialNotification $notice): array => [$from = Carbon::parse($notice->data['occurred_at']), $from->copy()->addHours(self::GROUP_HOURS)];
        $added = CollectionItem::query()->with(['franchise:id,title,title_english', 'character:id,name'])
            ->where(function (Builder $query) use ($notices, $window): void {
                foreach ($notices as $notice) {
                    $query->orWhere(fn (Builder $one) => $one->where('collection_id', $notice->collection_id)->whereBetween('created_at', $window($notice)));
                }
            })->orderBy('id')->get();

        return $notices->mapWithKeys(function (SocialNotification $notice) use ($added, $window): array {
            $mine = $added->filter(fn (CollectionItem $item) => $item->collection_id === $notice->collection_id && $item->created_at->between(...$window($notice)));
            $shown = $mine->firstWhere('id', $notice->data['item_id'] ?? null) ?? $mine->first();

            return [$notice->id => [
                'title' => $shown?->franchise?->title ?? $shown?->character?->name,
                'title_english' => $shown?->franchise?->title_english,
                'more' => max(0, $mine->count() - 1),
            ]];
        })->all();
    }

    /** Reserva a vez: um aviso por pessoa em cada intervalo, mesmo com vários itens seguidos. */
    private function claim(int $followId): bool
    {
        return DB::table('collection_follows')->where('id', $followId)
            ->where(fn ($query) => $query->whereNull('notified_at')->orWhere('notified_at', '<=', now()->subHours(self::GROUP_HOURS)))
            ->update(['notified_at' => now()]) === 1;
    }
}
