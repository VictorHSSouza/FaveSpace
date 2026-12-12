<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Par entre um anime da fonte atual e o item equivalente numa fonte nova do catálogo. */
class CatalogMatch extends Model
{
    public const TARGETS = ['mal', 'tmdb'];

    protected $fillable = ['anime_id', 'target', 'external_id', 'method', 'note'];

    protected function casts(): array
    {
        return ['external_id' => 'integer'];
    }

    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }
}
