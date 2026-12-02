<?php

namespace App\Models;

use App\Services\AudienceAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Coleção temática de animes ou de personagens. */
class Collection extends Model
{
    public const KINDS = ['anime', 'character'];

    public const MAX_ITEMS = 100;

    public const MAX_PER_USER = 50;

    protected $fillable = ['user_id', 'title', 'description', 'kind', 'visibility'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CollectionItem::class)->orderBy('position')->orderBy('id');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'collection_follows')->withTimestamps();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(CollectionComment::class);
    }

    /** Coleções que o leitor pode ver: dono ativo, sem bloqueio e a audiência escolhida. */
    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        $query->whereHas('user', fn (Builder $users) => $users->active())
            ->whereNotIn('collections.user_id', $viewer->blockedUserIds());

        return AudienceAccess::constrain($query, $viewer, 'collections.visibility', 'collections.user_id');
    }

    /** Contadores e o estado do leitor para cartões e para a página. */
    public function scopeWithCardState(Builder $query, User $viewer): Builder
    {
        return $query->with('user:id,name,username,avatar')
            ->withCount(['items', 'followers', 'comments' => fn (Builder $comments) => $comments->whereHas('user', fn (Builder $users) => $users->active())->whereNotIn('user_id', $viewer->blockedUserIds())])
            ->withExists(['followers as viewer_follows' => fn (Builder $users) => $users->where('collection_follows.user_id', $viewer->id)]);
    }
}
