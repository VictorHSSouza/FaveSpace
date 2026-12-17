<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pedido de "baixar meus dados": o arquivo fica no disco privado por 24 horas. */
class AccountExport extends Model
{
    public const PENDING = 'pending';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    /** Horas que o arquivo fica disponível. */
    public const HOURS_AVAILABLE = 24;

    protected $fillable = ['user_id', 'status', 'path', 'size', 'expires_at'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'size' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDownloadable(): bool
    {
        return $this->status === self::READY && $this->path !== null && $this->expires_at?->isFuture() === true;
    }
}
