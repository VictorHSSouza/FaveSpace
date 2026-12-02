<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tier list publicada por link (a imagem fica no disco privado e sai pela API). */
class TierShare extends Model
{
    public const CATEGORIES = ['franchise', 'character'];

    protected $fillable = ['user_id', 'category', 'token', 'image_path'];

    protected $hidden = ['image_path'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Links que ainda valem: o dono não está suspenso. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereHas('user', fn (Builder $users) => $users->active());
    }

    /** Endereço que vai para as redes: a página com a prévia (Open Graph), servida pela API. */
    public function shareUrl(): string
    {
        return self::publicUrl("/share/tiers/{$this->token}");
    }

    /** Imagem pública, com a versão na query para o cache trocar quando a pessoa republicar. */
    public function imageUrl(): string
    {
        return self::publicUrl("/api/v1/public/tier-shares/{$this->token}/image").'?v='.$this->updated_at?->timestamp;
    }

    /** Página da tier list no site. */
    public function appUrl(): string
    {
        return rtrim((string) config('services.frontend_url'), '/')."/t/{$this->token}";
    }

    /** Endereço no domínio público do app (APP_URL), que repassa /api e /share para a API. */
    private static function publicUrl(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    public function categoryLabel(): string
    {
        return $this->category === 'character' ? 'personagens' : 'animes';
    }
}
