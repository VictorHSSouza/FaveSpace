<?php

namespace App\Services;

use App\Models\CatalogFavorite;
use App\Models\ReviewInteraction;
use App\Models\User;
use App\ReviewInteractionKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A coleção automática "Favoritos": animes e personagens marcados com o coração. As resenhas
 * salvas são sempre só do dono, qualquer que seja a audiência escolhida.
 */
class FavoriteShelf
{
    /** O dono, quando o leitor pode ver os favoritos dele. */
    public static function ownerFor(User $viewer, int $ownerId): ?User
    {
        $query = User::active()->whereNotIn('users.id', $viewer->blockedUserIds());

        return AudienceAccess::constrain($query, $viewer, 'users.favorites_visibility', 'users.id')->find($ownerId);
    }

    /** Favoritos do dono que ainda existem para o leitor (sem catálogo adulto ou removido). */
    public static function items(User $owner, User $viewer): Builder
    {
        return CatalogFavorite::where('user_id', $owner->id)->visibleTo($viewer);
    }

    /**
     * Contadores e as capas mais recentes.
     *
     * @return array{animes_count: int, characters_count: int, reviews_count: int, covers: Collection<int, array{title: ?string, image: ?string}>}
     */
    public static function summary(User $owner, User $viewer): array
    {
        $covers = fn (string $column): Collection => self::items($owner, $viewer)->whereNotNull($column)->with([
            'franchise.representative.images',
            'character' => fn ($characters) => $characters->withImage(),
        ])->orderByDesc('created_at')->orderByDesc('id')->limit(4)->get()->map(fn (CatalogFavorite $favorite): array => [
            'title' => $favorite->franchise?->title ?? $favorite->character?->name,
            'image' => $favorite->franchise?->representative?->coverImageUrl() ?? $favorite->character?->image,
        ]);
        $animes = $covers('franchise_id');
        $characters = $covers('character_id');

        return [
            'animes_count' => self::items($owner, $viewer)->whereNotNull('franchise_id')->count(),
            'characters_count' => self::items($owner, $viewer)->whereNotNull('character_id')->count(),
            'reviews_count' => $owner->is($viewer) ? ReviewInteraction::where('user_id', $owner->id)->where('kind', ReviewInteractionKind::Favorite)
                ->whereNull('review_comment_id')->visibleTo($viewer)->count() : 0,
            // Dois animes e dois personagens; se faltar de um lado, o outro completa.
            'covers' => $animes->take(2)->concat($characters->take(2))->concat($animes->skip(2))->concat($characters->skip(2))->take(4)->values(),
        ];
    }
}
