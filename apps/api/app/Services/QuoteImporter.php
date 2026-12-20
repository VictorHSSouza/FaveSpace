<?php

namespace App\Services;

use App\Models\Character;
use App\Models\CharacterQuote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Importação em lote de citações pela moderação. Cada item aponta o personagem pelo id do AniList
 * ou do MAL, iguais em todos os ambientes. A prévia só classifica; a confirmação grava, numa
 * transação, as novas como aprovadas. Uma citação repetida (mesma `seed_key`, ou o mesmo texto
 * no mesmo personagem, em qualquer status) não entra de novo.
 */
class QuoteImporter
{
    public const LANGUAGES = ['pt-BR', 'en', 'ja', 'es'];

    public const MAX_TEXT = 2000;

    /** O relatório vai para a tela de moderação: mensagens por item em português. */
    private const MESSAGES = [
        'character_anilist_id.required_without' => 'Informe o character_anilist_id ou o character_mal_id.',
        'character_mal_id.required_without' => 'Informe o character_anilist_id ou o character_mal_id.',
        'character_anilist_id.prohibits' => 'Use só um id: character_anilist_id ou character_mal_id, não os dois.',
        'character_anilist_id.integer' => 'O character_anilist_id deve ser um número inteiro.',
        'character_anilist_id.min' => 'O character_anilist_id deve ser maior que zero.',
        'character_mal_id.integer' => 'O character_mal_id deve ser um número inteiro.',
        'character_mal_id.min' => 'O character_mal_id deve ser maior que zero.',
        'text.required' => 'Informe o text.',
        'text.string' => 'O text deve ser um texto.',
        'text.min' => 'O text precisa de pelo menos :min caracteres.',
        'text.max' => 'O text passa do limite de :max caracteres.',
        'language.in' => 'O language deve ser pt-BR, en, ja ou es.',
        'is_spoiler.boolean' => 'O is_spoiler deve ser true ou false.',
        'seed_key.string' => 'A seed_key deve ser um texto.',
        'seed_key.max' => 'A seed_key passa do limite de :max caracteres.',
    ];

    /**
     * @param  list<mixed>  $items
     * @return array{dry_run: bool, summary: array<string, int>, items: list<array<string, mixed>>}
     */
    public function import(array $items, bool $dryRun): array
    {
        $results = [];
        $seen = [];

        foreach ($items as $index => $item) {
            $result = $this->classify($index, $item);

            foreach ($result['keys'] ?? [] as $key) {
                if (isset($seen[$key])) {
                    $result = $this->invalid($result, 'A mesma citação aparece mais de uma vez no lote (item '.($seen[$key] + 1).').');
                    break;
                }
            }
            foreach ($result['keys'] ?? [] as $key) {
                $seen[$key] = $index;
            }

            $results[] = $result;
        }

        if (! $dryRun) {
            DB::transaction(function () use ($results) {
                foreach ($results as $result) {
                    if ($result['status'] === 'new') {
                        $this->write($result);
                    }
                }
            });
        }

        $summary = array_fill_keys(['new', 'duplicate', 'not_found', 'invalid'], 0);
        foreach ($results as $result) {
            $summary[$result['status']]++;
        }

        return [
            'dry_run' => $dryRun,
            'summary' => $summary,
            'items' => array_map(fn (array $result) => array_diff_key($result, array_flip(['keys', 'seed_key_value'])), $results),
        ];
    }

    /** @return array<string, mixed> */
    private function classify(int $index, mixed $item): array
    {
        $item = is_array($item) ? $item : [];
        $base = [
            'index' => $index,
            'character_anilist_id' => is_int($item['character_anilist_id'] ?? null) ? $item['character_anilist_id'] : null,
            'character_mal_id' => is_int($item['character_mal_id'] ?? null) ? $item['character_mal_id'] : null,
            'character' => null,
            'text' => null,
            'language' => 'pt-BR',
            'is_spoiler' => false,
            'error' => null,
        ];

        $validator = Validator::make($item, [
            'character_anilist_id' => ['nullable', 'integer', 'min:1', 'required_without:character_mal_id', 'prohibits:character_mal_id'],
            'character_mal_id' => ['nullable', 'integer', 'min:1', 'required_without:character_anilist_id'],
            'text' => ['required', 'string', 'min:3', 'max:'.self::MAX_TEXT],
            'language' => ['sometimes', 'in:'.implode(',', self::LANGUAGES)],
            'is_spoiler' => ['sometimes', 'boolean'],
            'seed_key' => ['sometimes', 'nullable', 'string', 'max:100'],
        ], self::MESSAGES);

        if ($validator->fails()) {
            return $this->invalid($base, $validator->errors()->first());
        }

        $data = $validator->validated();
        $text = self::normalize($data['text']);
        if (mb_strlen($text) < 3) {
            return $this->invalid($base, 'O texto ficou curto demais depois da limpeza.');
        }

        $base['text'] = $text;
        $base['language'] = $data['language'] ?? 'pt-BR';
        $base['is_spoiler'] = (bool) ($data['is_spoiler'] ?? false);
        $seedKey = ($data['seed_key'] ?? null) ?: null;
        $base['seed_key_value'] = $seedKey;
        $target = isset($data['character_anilist_id']) ? 'anilist:'.$data['character_anilist_id'] : 'mal:'.$data['character_mal_id'];
        $base['keys'] = array_values(array_filter([
            $seedKey ? 'seed:'.$seedKey : null,
            'text:'.$target.':'.mb_strtolower($text),
        ]));

        if ($seedKey && CharacterQuote::where('seed_key', $seedKey)->exists()) {
            return ['status' => 'duplicate'] + $base;
        }

        $character = $this->find($data['character_anilist_id'] ?? null, $data['character_mal_id'] ?? null);
        if ($character === null) {
            return ['status' => 'not_found'] + $base;
        }

        $base['character'] = ['id' => $character->id, 'name' => $character->name];
        $repeated = CharacterQuote::where('character_id', $character->id)->pluck('text')
            ->contains(fn (string $existing) => mb_strtolower(self::normalize($existing)) === mb_strtolower($text));

        return ['status' => $repeated ? 'duplicate' : 'new'] + $base;
    }

    /** Espaços nas pontas e quebras de linha do Windows saem; as quebras do texto ficam. */
    private static function normalize(string $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $text));
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function invalid(array $result, string $error): array
    {
        unset($result['keys'], $result['seed_key_value']);

        return ['status' => 'invalid'] + array_merge($result, ['error' => $error, 'character' => null]);
    }

    /**
     * O personagem visível no site (provedor ativo, sem conteúdo adulto) pelos ids externos:
     * `anilist_id` só acha quando o provedor ativo é o AniList; `mal_id` vale para os dois.
     */
    private function find(?int $anilistId, ?int $malId): ?Character
    {
        $query = Character::query()->forActiveProvider()->withoutAdultOnly();

        if ($anilistId !== null) {
            return $query->where('source', 'anilist')->where('external_id', $anilistId)->first();
        }

        return $query->where('mal_id', $malId)->orderBy('id')->first();
    }

    /** @param  array<string, mixed>  $result */
    private function write(array $result): void
    {
        $quote = new CharacterQuote([
            'character_id' => $result['character']['id'],
            'text' => $result['text'],
            'language' => $result['language'],
            'is_spoiler' => $result['is_spoiler'],
            'status' => 'approved',
            'reviewed_at' => now(),
        ]);
        $quote->seed_key = $result['seed_key_value'];
        $quote->save();
    }
}
