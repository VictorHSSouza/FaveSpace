<?php

namespace App\Services;

use Illuminate\Http\Request;

/**
 * Em que idioma mostrar as descrições do catálogo: o pedido em `?lang=` ou, sem ele, o
 * primeiro idioma conhecido do `Accept-Language`; depois `pt-BR` e, por fim, o inglês do
 * provedor. Uma futura preferência na conta entra no topo da cadeia sem mudar o contrato.
 */
class DescriptionLanguages
{
    /** Idiomas em que o FaveSpace publica descrições. */
    public const SUPPORTED = ['pt-BR', 'en'];

    private const FALLBACK = ['pt-BR', 'en'];

    /** @return list<string> */
    public static function chain(Request $request): array
    {
        return array_values(array_unique(array_filter([self::requested($request), ...self::FALLBACK])));
    }

    public static function requested(Request $request): ?string
    {
        $query = $request->query('lang');
        if (is_string($query) && ($language = self::match($query)) !== null) {
            return $language;
        }

        foreach ($request->getLanguages() as $tag) {
            if (($language = self::match($tag)) !== null) {
                return $language;
            }
        }

        return null;
    }

    /** `pt_br`, `pt-BR` e `pt` viram `pt-BR`; `en-US` vira `en`; o resto não é atendido. */
    public static function match(string $tag): ?string
    {
        $tag = strtolower(str_replace('_', '-', trim($tag)));
        $primary = explode('-', $tag)[0];

        foreach (self::SUPPORTED as $language) {
            if (strtolower($language) === $tag) {
                return $language;
            }
        }

        foreach (self::SUPPORTED as $language) {
            if (strtolower(explode('-', $language)[0]) === $primary) {
                return $language;
            }
        }

        return null;
    }
}
