<?php

namespace App\Models\Concerns;

use App\Models\Description;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Descrições por idioma de um item do catálogo (anime ou personagem).
 */
trait HasDescriptions
{
    public function descriptions(): MorphMany
    {
        return $this->morphMany(Description::class, 'describable');
    }

    /** O texto original do provedor, em inglês. */
    public function providerDescription(): MorphOne
    {
        return $this->morphOne(Description::class, 'describable')
            ->where('origin', 'provider')
            ->where('language', Description::PROVIDER_LANGUAGE);
    }

    protected function providerDescriptionText(): ?string
    {
        return $this->providerDescription?->text;
    }
}
