<?php

namespace App\Http\Resources;

use App\Models\SocialNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Notificação pronta para a interface: quem fez, o quê e para onde levar,
 * sem o cliente precisar interpretar o JSON bruto de `data`.
 *
 * @mixin SocialNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $this->relationLoaded('actor') ? $this->actor : null;

        return [
            'id' => $this->id,
            'kind' => $this->social_kind,
            'action' => $this->data['action'] ?? null,
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
            'actor' => $actor ? [
                'id' => $actor->id,
                'name' => $actor->name,
                'username' => $actor->username,
                'avatar' => $actor->avatar,
            ] : null,
            'target' => $this->target(),
            'excerpt' => $this->relationLoaded('reviewComment') && $this->reviewComment
                ? Str::limit($this->reviewComment->body, 140)
                : null,
            'follow_request_id' => $this->social_kind === 'follow_requested' ? $this->follow_request_id : null,
        ];
    }

    /**
     * Para onde a notificação leva: uma entrada da biblioteca, um personagem ou um perfil.
     *
     * @return array{type: string, id: int, owner_id: int|null}|null
     */
    private function target(): ?array
    {
        $entry = fn (?object $list): ?array => $list ? ['type' => 'entry', 'id' => $list->id, 'owner_id' => $list->user_id] : null;

        return match (true) {
            $this->franchise_list_review_id !== null && $this->relationLoaded('franchiseListReview') => $entry($this->franchiseListReview?->franchiseList),
            $this->anime_list_review_id !== null && $this->relationLoaded('animeListReview') => $entry($this->animeListReview?->animeList?->franchiseList),
            $this->character_list_review_id !== null && $this->relationLoaded('characterListReview') => ($list = $this->characterListReview?->characterList)
                ? ['type' => 'character', 'id' => $list->character_id, 'owner_id' => $list->user_id]
                : null,
            $this->franchise_list_id !== null && $this->relationLoaded('franchiseList') => $entry($this->franchiseList),
            $this->actor_id !== null => ['type' => 'profile', 'id' => $this->actor_id, 'owner_id' => null],
            default => null,
        };
    }
}
