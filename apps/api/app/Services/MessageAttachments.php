<?php

namespace App\Services;

use App\Models\AnimeListReview;
use App\Models\Character;
use App\Models\CharacterListReview;
use App\Models\Franchise;
use App\Models\FranchiseListReview;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Anime, personagem, resenha, tier list ou favoritos enviados numa mensagem. A mensagem guarda só a
 * referência; o cartão é montado com o acesso de quem lê, e some ("indisponível") quando ela
 * não pode mais ver o item.
 */
class MessageAttachments
{
    public const TYPES = ['franchise', 'character', 'review', 'tiers', 'favorites'];

    public function __construct(private ReviewAccessService $reviews) {}

    /**
     * Confere se quem envia vê o item e devolve as colunas do anexo.
     *
     * @param  array{type: string, id: int, kind?: string|null}  $input
     * @return array{attachment_type: string, attachment_id: int, attachment_key: string|null}
     */
    public function prepare(User $sender, array $input): array
    {
        $type = $input['type'];
        $key = $input['kind'] ?? null;
        if ($type === 'review' && ! in_array($key, ['franchise', 'anime', 'character'], true)) {
            throw ValidationException::withMessages(['attachment.kind' => 'Informe o tipo da resenha.']);
        }
        if ($type === 'tiers' && ! in_array($key, ['franchise', 'anime', 'character'], true)) {
            throw ValidationException::withMessages(['attachment.kind' => 'Informe qual tier list.']);
        }
        if (! in_array($type, ['review', 'tiers'], true)) {
            $key = null;
        }
        $columns = ['attachment_type' => $type, 'attachment_id' => (int) $input['id'], 'attachment_key' => $key];
        if ($this->card($sender, $type, (int) $input['id'], $key) === null) {
            throw ValidationException::withMessages(['attachment' => 'Este item não está disponível para enviar.']);
        }

        return $columns;
    }

    /**
     * Cartões das mensagens para quem lê, por ID da mensagem.
     *
     * @param  iterable<Message>  $messages
     * @return array<int, array<string, mixed>>
     */
    public function cards(User $viewer, iterable $messages): array
    {
        $cards = [];
        $seen = [];
        foreach ($messages as $message) {
            if ($message->attachment_type === null || $message->isGone()) {
                continue;
            }
            // O mesmo item enviado várias vezes na página é conferido uma vez só.
            $ref = "{$message->attachment_type}:{$message->attachment_id}:{$message->attachment_key}";
            $seen[$ref] ??= $this->card($viewer, $message->attachment_type, (int) $message->attachment_id, $message->attachment_key)
                ?? ['type' => $message->attachment_type, 'available' => false];
            $cards[$message->id] = $seen[$ref];
        }

        return $cards;
    }

    private function card(User $viewer, string $type, int $id, ?string $key): ?array
    {
        return match ($type) {
            'franchise' => $this->franchise($viewer, $id),
            'character' => $this->character($viewer, $id),
            'review' => $this->review($viewer, (string) $key, $id),
            'tiers' => $this->tiers($viewer, $id, (string) $key),
            'favorites' => $this->favorites($viewer, $id),
            default => null,
        };
    }

    private function franchise(User $viewer, int $id): ?array
    {
        if (! $viewer->can('anime.view')) {
            return null;
        }
        $franchise = Franchise::forActiveProvider()->withoutHentai()->with('representative.images')->find($id);

        return $franchise ? [
            'type' => 'franchise', 'available' => true, 'id' => $franchise->id,
            'title' => $franchise->title, 'title_english' => $franchise->title_english,
            'image' => $franchise->representative?->coverImageUrl(),
        ] : null;
    }

    private function character(User $viewer, int $id): ?array
    {
        if (! $viewer->can('character.view')) {
            return null;
        }
        $character = Character::forActiveProvider()->withoutAdultOnly()->withImage()->find($id);

        return $character ? ['type' => 'character', 'available' => true, 'id' => $character->id, 'name' => $character->name, 'image' => $character->image] : null;
    }

    private function review(User $viewer, string $kind, int $id): ?array
    {
        try {
            $review = $this->reviews->resolve($viewer, $kind, $id);
        } catch (HttpExceptionInterface|ModelNotFoundException) {
            return null;
        }
        $list = $this->reviews->ownerList($review);
        $author = $list?->user;
        [$title, $image] = match (true) {
            $review instanceof CharacterListReview => [$list->character?->name, Character::withImage()->find($list->character_id)?->image],
            $review instanceof AnimeListReview => [$review->animeList?->anime?->title, $review->animeList?->anime?->coverImageUrl()],
            $review instanceof FranchiseListReview => [$list->franchise?->title, $list->franchise?->representative?->coverImageUrl()],
        };

        return [
            'type' => 'review', 'available' => true, 'kind' => $kind, 'id' => $review->id,
            'author' => $author ? ['id' => $author->id, 'name' => $author->name, 'avatar' => $author->avatar] : null,
            'title' => $title, 'image' => $image, 'franchise_id' => $list?->franchise_id,
            'excerpt' => $review->contains_spoilers ? null : Str::limit((string) $review->review, 200),
            'contains_spoilers' => (bool) $review->contains_spoilers,
        ];
    }

    /** Favoritos de uma pessoa (`id`), com a audiência que ela escolheu. */
    private function favorites(User $viewer, int $ownerId): ?array
    {
        $owner = FavoriteShelf::ownerFor($viewer, $ownerId);

        return $owner ? ['type' => 'favorites', 'available' => true, 'owner' => $owner->only(['id', 'name', 'avatar'])] : null;
    }

    /** Tier list de uma pessoa (`id`), na categoria `key`, com o acesso do perfil dela. */
    private function tiers(User $viewer, int $ownerId, string $category): ?array
    {
        $owner = User::active()->withAudienceState($viewer)->find($ownerId);
        if (! $owner || $viewer->hasBlockedInteractionWith($owner->id) || ! $owner->viewer_can_view_content) {
            return null;
        }

        return ['type' => 'tiers', 'available' => true, 'kind' => $category, 'owner' => ['id' => $owner->id, 'name' => $owner->name, 'avatar' => $owner->avatar]];
    }
}
