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

    /**
     * As descrições publicadas: no máximo uma por idioma (índice único parcial). É o que a
     * API carrega por padrão, numa consulta por lote, para escolher o idioma sem N+1.
     */
    public function approvedDescriptions(): MorphMany
    {
        return $this->morphMany(Description::class, 'describable')->where('status', 'approved');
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
        if ($this->relationLoaded('approvedDescriptions')) {
            return $this->approvedDescriptions
                ->first(fn (Description $description) => $description->origin === 'provider'
                    && $description->language === Description::PROVIDER_LANGUAGE)?->text;
        }

        return $this->providerDescription?->text;
    }

    /**
     * A descrição publicada no primeiro idioma da cadeia que tiver uma.
     *
     * @param  list<string>  $languages
     */
    public function describeIn(array $languages): ?Description
    {
        $approved = $this->approvedDescriptions->keyBy('language');

        foreach ($languages as $language) {
            if ($approved->has($language)) {
                return $approved->get($language);
            }
        }

        return null;
    }

    /** @return list<string> */
    public function describedLanguages(): array
    {
        return $this->approvedDescriptions->pluck('language')->unique()->sort()->values()->all();
    }
}
