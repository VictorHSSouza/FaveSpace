<?php

namespace App\Http\Resources;

use App\Models\Anime;
use App\Models\Character;
use App\Models\Description;
use App\Services\DescriptionLanguages;
use Illuminate\Http\Request;

/**
 * Os campos `description` e `description_languages` de animes, franquias e personagens: a
 * descrição publicada no idioma pedido (com a cadeia de DescriptionLanguages) e a origem
 * do texto, para a interface mostrar o selo certo.
 */
class DescriptionFields
{
    /** @return array{description: ?array<string, mixed>, description_languages: list<string>} */
    public static function for(Anime|Character|null $describable, Request $request): array
    {
        if ($describable === null) {
            return ['description' => null, 'description_languages' => []];
        }

        $description = $describable->describeIn(DescriptionLanguages::chain($request));

        return [
            'description' => $description ? self::present($description) : null,
            'description_languages' => $describable->describedLanguages(),
        ];
    }

    /** @return array<string, mixed> */
    private static function present(Description $description): array
    {
        $author = $description->origin === 'community' && $description->submitted_by !== null
            ? $description->submitter
            : null;

        return [
            'text' => $description->text,
            'language' => $description->language,
            'origin' => $description->origin,
            'provider' => $description->provider,
            'source_credit' => $description->source_credit,
            'has_spoilers' => $description->has_spoilers,
            'author' => $author ? ['id' => $author->id, 'name' => $author->name, 'username' => $author->username] : null,
        ];
    }
}
