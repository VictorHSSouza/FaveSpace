<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\Character;
use App\Models\Description;

class DescriptionService
{
    /**
     * Grava o texto do provedor como a descrição em inglês do item. Só a linha de origem
     * `provider` muda: textos do FaveSpace, da comunidade e traduções ficam como estão.
     * Sem texto no provedor, a descrição do provedor sai, como a coluna antiga ficava nula.
     */
    public function syncProviderText(Anime|Character $describable, ?string $rawText, string $provider): void
    {
        $normalized = DescriptionText::normalize($rawText);

        if ($normalized['text'] === null) {
            $describable->providerDescription()->delete();
        } else {
            $describable->descriptions()->updateOrCreate(
                ['origin' => 'provider', 'language' => Description::PROVIDER_LANGUAGE],
                [
                    'text' => $normalized['text'],
                    'provider' => $provider,
                    'source_credit' => $normalized['source_credit'],
                    'status' => 'approved',
                ],
            );
        }

        $describable->unsetRelation('providerDescription')->unsetRelation('approvedDescriptions');
    }

    /**
     * Sinopse em português que a própria fonte oferece. Só ocupa o lugar de outra da mesma fonte:
     * uma tradução revisada ou enviada por alguém continua valendo.
     */
    public function syncProviderTranslation(Anime|Character $describable, ?string $rawText, string $provider): void
    {
        $current = $describable->descriptions()->where('language', 'pt-BR')->where('status', 'approved')->first();
        if ($current !== null && ($current->origin !== 'provider' || $current->provider !== $provider)) {
            return;
        }
        $normalized = DescriptionText::normalize($rawText);
        if ($normalized['text'] === null) {
            $current?->delete();
        } else {
            $describable->descriptions()->updateOrCreate(
                ['origin' => 'provider', 'language' => 'pt-BR'],
                ['text' => $normalized['text'], 'provider' => $provider, 'source_credit' => $normalized['source_credit'], 'status' => 'approved'],
            );
        }

        $describable->unsetRelation('approvedDescriptions');
    }
}
