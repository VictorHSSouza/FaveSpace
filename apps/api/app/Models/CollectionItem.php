<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um anime (franquia) ou um personagem dentro de uma coleção, com a nota de quem montou. */
class CollectionItem extends Model
{
    /** Tamanho da coluna `note`. */
    public const NOTE_MAX_LENGTH = 280;

    protected $fillable = ['collection_id', 'franchise_id', 'character_id', 'position', 'note'];

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    public function franchise(): BelongsTo
    {
        return $this->belongsTo(Franchise::class);
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }
}
