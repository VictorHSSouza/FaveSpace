<?php

namespace App\Services;

/**
 * Limpa as descrições que chegam dos provedores (markdown e HTML do AniList/Jikan) antes de
 * guardá-las: tira os trechos de spoiler (~!…!~), links, negrito/itálico e tags, preservando os
 * parágrafos, e separa o crédito final ("(Source: IMDB)", "[Written by MAL Rewrite]").
 */
class DescriptionText
{
    /**
     * @return array{text: ?string, source_credit: ?string}
     */
    public static function normalize(?string $text): array
    {
        if ($text === null) {
            return ['text' => null, 'source_credit' => null];
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/~!.*?!~/su', '', $text);
        $text = preg_replace('/<br\s*\/?>\n?/iu', "\n", $text);
        $text = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', '$1', $text);
        $text = preg_replace('/(\*\*|__)(.+?)\1/u', '$2', $text);
        $text = preg_replace('/(^|[^\w])([_*])([^_*\n]+)\2(?=[^\w]|$)/mu', '$1$3', $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $credit = null;
        $creditPattern = '/\s*(?:\(\s*source:\s*([^)]+?)\s*\)|\[\s*written by\s+([^\]]+?)\s*\])\s*$/iu';
        if (preg_match($creditPattern, $text, $match)) {
            $credit = ($match[1] ?? '') !== '' ? $match[1] : $match[2];
            $text = preg_replace($creditPattern, '', $text);
        }

        $text = preg_replace('/[ \t]+\n/u', "\n", $text);
        $text = trim(preg_replace('/\n{3,}/u', "\n\n", $text));

        return [
            'text' => $text === '' ? null : $text,
            'source_credit' => $credit === null ? null : mb_substr($credit, 0, 120),
        ];
    }
}
