<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\Character;
use App\Models\Description;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Importação em lote de descrições revisadas pela moderação (PLANS.md, etapa 2B). Cada item
 * aponta o anime ou personagem pelos ids do AniList ou do MAL, que são os mesmos em todos os
 * ambientes. A prévia só classifica; a confirmação grava, numa transação, a descrição como
 * texto do FaveSpace aprovado e marca a aprovada anterior do mesmo idioma como `replaced`.
 */
class DescriptionImporter
{
    /** Idiomas aceitos na importação, por enquanto. */
    public const LANGUAGES = ['pt-BR'];

    public const MAX_TEXT = 10000;

    /** O relatório vai para a tela de moderação: mensagens por item em português. */
    private const MESSAGES = [
        'type.required' => 'Informe o type: anime ou character.',
        'type.in' => 'O type deve ser anime ou character.',
        'anilist_id.required_without' => 'Informe o anilist_id ou o mal_id.',
        'mal_id.required_without' => 'Informe o anilist_id ou o mal_id.',
        'anilist_id.prohibits' => 'Use só um id: anilist_id ou mal_id, não os dois.',
        'anilist_id.integer' => 'O anilist_id deve ser um número inteiro.',
        'anilist_id.min' => 'O anilist_id deve ser maior que zero.',
        'mal_id.integer' => 'O mal_id deve ser um número inteiro.',
        'mal_id.min' => 'O mal_id deve ser maior que zero.',
        'language.required' => 'Informe o language (pt-BR).',
        'language.in' => 'Por enquanto, só o idioma pt-BR é aceito.',
        'text.required' => 'Informe o text.',
        'text.string' => 'O text deve ser um texto.',
        'text.max' => 'O text passa do limite de :max caracteres.',
        'source_credit.string' => 'O source_credit deve ser um texto.',
        'source_credit.max' => 'O source_credit passa do limite de :max caracteres.',
        'has_spoilers.boolean' => 'O has_spoilers deve ser true ou false.',
    ];

    /**
     * @param  list<mixed>  $items
     * @return array{dry_run: bool, summary: array<string, int>, items: list<array<string, mixed>>}
     */
    public function import(array $items, User $moderator, bool $dryRun): array
    {
        $results = [];
        $seen = [];

        foreach ($items as $index => $item) {
            $result = $this->classify($index, $item);

            if (isset($result['key'])) {
                if (isset($seen[$result['key']])) {
                    $result = $this->invalid($result, 'O mesmo item e idioma aparece mais de uma vez no lote (item '.($seen[$result['key']] + 1).').');
                } else {
                    $seen[$result['key']] = $index;
                }
            }

            $results[] = $result;
        }

        if (! $dryRun) {
            DB::transaction(function () use ($results, $moderator) {
                foreach ($results as $result) {
                    if (in_array($result['status'], ['new', 'replace'], true)) {
                        $this->write($result, $moderator);
                    }
                }
            });
        }

        $summary = array_fill_keys(['new', 'replace', 'unchanged', 'not_found', 'invalid'], 0);
        foreach ($results as $result) {
            $summary[$result['status']]++;
        }

        return [
            'dry_run' => $dryRun,
            'summary' => $summary,
            'items' => array_map(fn (array $result) => array_diff_key($result, array_flip(['key', 'model', 'current_model', 'values'])), $results),
        ];
    }

    /** @return array<string, mixed> */
    private function classify(int $index, mixed $item): array
    {
        $item = is_array($item) ? $item : [];
        $base = [
            'index' => $index,
            'type' => is_string($item['type'] ?? null) ? $item['type'] : null,
            'anilist_id' => is_int($item['anilist_id'] ?? null) ? $item['anilist_id'] : null,
            'mal_id' => is_int($item['mal_id'] ?? null) ? $item['mal_id'] : null,
            'language' => is_string($item['language'] ?? null) ? $item['language'] : null,
            'target' => null,
            'current' => null,
            'text' => null,
            'source_credit' => null,
            'has_spoilers' => false,
            'error' => null,
        ];

        $validator = Validator::make($item, [
            'type' => ['required', 'in:anime,character'],
            'anilist_id' => ['nullable', 'integer', 'min:1', 'required_without:mal_id', 'prohibits:mal_id'],
            'mal_id' => ['nullable', 'integer', 'min:1', 'required_without:anilist_id'],
            'language' => ['required', 'in:'.implode(',', self::LANGUAGES)],
            'text' => ['required', 'string', 'max:'.self::MAX_TEXT],
            'source_credit' => ['nullable', 'string', 'max:120'],
            'has_spoilers' => ['sometimes', 'boolean'],
        ], self::MESSAGES);

        if ($validator->fails()) {
            return $this->invalid($base, $validator->errors()->first());
        }

        $data = $validator->validated();
        $normalized = DescriptionText::normalize($data['text']);
        if ($normalized['text'] === null) {
            return $this->invalid($base, 'O texto ficou vazio depois da limpeza.');
        }

        $base['text'] = $normalized['text'];
        $base['source_credit'] = ($data['source_credit'] ?? null) ?: $normalized['source_credit'];
        $base['has_spoilers'] = (bool) ($data['has_spoilers'] ?? false);
        $base['key'] = $data['type'].':'.(isset($data['anilist_id']) ? 'anilist:'.$data['anilist_id'] : 'mal:'.$data['mal_id']).':'.$data['language'];

        $model = $this->find($data['type'], $data['anilist_id'] ?? null, $data['mal_id'] ?? null);
        if ($model === null) {
            return ['status' => 'not_found'] + $base;
        }

        $base['model'] = $model;
        $base['target'] = [
            'id' => $model->id,
            'name' => $model instanceof Anime ? $model->title : $model->name,
        ];

        $current = $model->approvedDescriptions->firstWhere('language', $data['language']);
        $base['current_model'] = $current;
        $base['current'] = $current ? [
            'text' => $current->text,
            'origin' => $current->origin,
            'source_credit' => $current->source_credit,
            'has_spoilers' => $current->has_spoilers,
        ] : null;

        if ($current === null) {
            return ['status' => 'new'] + $base;
        }

        $unchanged = $current->text === $base['text']
            && $current->source_credit === $base['source_credit']
            && $current->has_spoilers === $base['has_spoilers'];

        return ['status' => $unchanged ? 'unchanged' : 'replace'] + $base;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function invalid(array $result, string $error): array
    {
        unset($result['key'], $result['model'], $result['current_model']);

        return ['status' => 'invalid'] + array_merge($result, ['error' => $error, 'target' => null, 'current' => null]);
    }

    /**
     * O item no catálogo pelos ids externos: `anilist_id` nas linhas importadas do AniList;
     * `mal_id` em qualquer provedor, preferindo o provedor ativo.
     */
    private function find(string $type, ?int $anilistId, ?int $malId): Anime|Character|null
    {
        $query = ($type === 'anime' ? Anime::query() : Character::query())->with('approvedDescriptions');

        if ($anilistId !== null) {
            return $query->where('source', 'anilist')->where('external_id', $anilistId)->first();
        }

        return $query->where('mal_id', $malId)
            ->orderByRaw('CASE WHEN source = ? THEN 0 ELSE 1 END', [config('services.anime.provider')])
            ->orderBy('id')
            ->first();
    }

    /** @param  array<string, mixed>  $result */
    private function write(array $result, User $moderator): void
    {
        /** @var Anime|Character $model */
        $model = $result['model'];
        $language = $result['language'];

        // A aprovada atual do idioma sai antes, para o índice de aprovada única aceitar a nova.
        $model->descriptions()->where('language', $language)->where('status', 'approved')
            ->lockForUpdate()->get()
            ->each(fn (Description $description) => $description->update(['status' => 'replaced']));

        $model->descriptions()->create([
            'language' => $language,
            'text' => $result['text'],
            'origin' => 'favespace',
            'provider' => null,
            'source_credit' => $result['source_credit'],
            'has_spoilers' => $result['has_spoilers'],
            'status' => 'approved',
            'submitted_by' => $moderator->id,
            'reviewed_by' => $moderator->id,
            'reviewed_at' => now(),
        ]);
    }
}
