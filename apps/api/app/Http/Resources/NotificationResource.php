<?php

namespace App\Http\Resources;

use App\Models\SocialNotification;
use App\Services\Achievements;
use App\Services\ReviewMentions;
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
                ? Str::limit(ReviewMentions::plain($this->reviewComment->body, $request->user()), 140)
                : null,
            // A resenha do aviso, para a interface abrir a tela dela.
            'review' => match (true) {
                $this->franchise_list_review_id !== null => ['kind' => 'franchise', 'id' => $this->franchise_list_review_id],
                $this->anime_list_review_id !== null => ['kind' => 'anime', 'id' => $this->anime_list_review_id],
                $this->character_list_review_id !== null => ['kind' => 'character', 'id' => $this->character_list_review_id],
                default => null,
            },
            'follow_request_id' => $this->social_kind === 'follow_requested' ? $this->follow_request_id : null,
            // Seguidor novo: o que o botão "Seguir de volta" precisa saber.
            'follow_state' => $this->social_kind === 'new_follower' && $actor ? [
                'visibility' => $actor->visibility,
                'viewer_follows' => (bool) $actor->viewer_follows,
                'viewer_follow_requested' => (bool) $actor->viewer_follow_requested,
            ] : null,
            'activity' => $this->social_kind === 'followed_activity' ? $this->activity() : null,
            // Item novo numa coleção seguida: a coleção, o item e quantos mais entraram logo depois.
            'collection' => $this->social_kind === 'collection_item' && $this->relationLoaded('collection') && $this->collection ? [
                'id' => $this->collection->id,
                'name' => $this->collection->title,
                ...($this->collection_summary ?? ['title' => null, 'title_english' => null, 'more' => 0]),
            ] : null,
            // Desafio: qual é, quantos outros abriram junto e, no resultado, o 1º lugar e o meu.
            'challenge' => $this->challenge_summary ?? null,
            // Citação sugerida: de qual personagem, para o texto e o link.
            'quote' => $this->social_kind === 'quote_suggestion' && $this->relationLoaded('characterQuote') && $this->characterQuote?->character ? [
                'id' => $this->characterQuote->id,
                'character_id' => $this->characterQuote->character->id,
                'character_name' => $this->characterQuote->character->name,
            ] : null,
            // Resumo da semana: os números de quando foi enviado; a página traz os detalhes.
            'weekly' => $this->social_kind === 'weekly_summary' ? [
                'week_start' => $this->data['week_start'] ?? null,
                'completed_count' => (int) ($this->data['completed_count'] ?? 0),
                'episodes' => (int) ($this->data['episodes'] ?? 0),
                'reviews_count' => (int) ($this->data['reviews_count'] ?? 0),
                'new_followers' => (int) ($this->data['new_followers'] ?? 0),
                'achievements' => (int) ($this->data['achievements'] ?? 0),
            ] : null,
            'achievement' => $this->social_kind === 'achievement' ? Achievements::summary($this->data['keys'] ?? []) : null,
            // Aviso de estreia: a temporada e a data prevista quando o aviso foi enviado.
            'anime' => $this->social_kind === 'season_premiere' && $this->anime_id !== null && $this->relationLoaded('anime') && $this->anime ? [
                'id' => $this->anime->id,
                'title' => $this->anime->title,
                'title_english' => $this->anime->title_english,
                'type' => $this->anime->type,
                'image' => $this->anime->relationLoaded('images') ? $this->anime->coverImageUrl() : null,
                'start_date' => $this->data['start_date'] ?? $this->anime->start_date?->toDateString(),
                'start_date_precision' => 'day',
            ] : null,
        ];
    }

    /**
     * Novidade de quem tem o sininho ligado; `more` soma o que a pessoa fez nas horas seguintes.
     *
     * @return array{kind: string|null, title: string|null, title_english: string|null, more: int}
     */
    private function activity(): array
    {
        $subject = $this->activitySubject();

        return [
            'kind' => $this->data['activity'] ?? null,
            'title' => $subject?->title ?? $subject?->name,
            'title_english' => $subject?->title_english,
            'more' => (int) $this->activity_more,
        ];
    }

    /**
     * Para onde a notificação leva: uma entrada da biblioteca, um personagem ou um perfil.
     *
     * @return array{type: string, id: int, owner_id: int|null, franchise_id?: int}|null
     */
    private function target(): ?array
    {
        $entry = fn (?object $list): ?array => $list ? ['type' => 'entry', 'id' => $list->id, 'owner_id' => $list->user_id, 'franchise_id' => $list->franchise_id] : null;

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
