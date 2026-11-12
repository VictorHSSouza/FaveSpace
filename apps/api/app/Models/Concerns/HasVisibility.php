<?php

namespace App\Models\Concerns;

use App\Visibility;

trait HasVisibility
{
    public function getIsPublicAttribute(): bool
    {
        return ($this->attributes['visibility'] ?? (($this->attributes['is_public'] ?? false) ? 'public' : 'private')) === 'public';
    }

    public function setIsPublicAttribute(mixed $value): void
    {
        $this->setVisibilityAttribute($value ? 'public' : 'private');
    }

    public function setVisibilityAttribute(Visibility|string $value): void
    {
        $visibility = $value instanceof Visibility ? $value : Visibility::from($value);
        $this->attributes['visibility'] = $visibility->value;
        $this->attributes['is_public'] = $visibility === Visibility::Public;
    }
}
