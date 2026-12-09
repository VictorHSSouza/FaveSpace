<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Descrição de um anime ou personagem em um idioma. `origin` diz de onde veio o texto:
 * do provedor do catálogo, do FaveSpace, da comunidade ou da tradução automática.
 */
class Description extends Model
{
    use HasFactory;

    public const ORIGINS = ['provider', 'favespace', 'community', 'machine'];

    public const STATUSES = ['pending', 'approved', 'rejected', 'replaced'];

    /** Idioma dos textos dos provedores. */
    public const PROVIDER_LANGUAGE = 'en';

    protected $fillable = [
        'describable_type',
        'describable_id',
        'language',
        'text',
        'origin',
        'provider',
        'source_credit',
        'has_spoilers',
        'status',
        'submitted_by',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'describable_id' => 'integer',
        'has_spoilers' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function describable(): MorphTo
    {
        return $this->morphTo();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
