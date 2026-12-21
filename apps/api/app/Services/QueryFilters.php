<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class QueryFilters
{
    public static function text(Builder|QueryBuilder $query, array $columns, string $term): void
    {
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($term))).'%';
        $query->where(function (Builder|QueryBuilder $search) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $search->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }

    public static function range(Builder $query, string $expression, array $filters, string $prefix): void
    {
        foreach (['min' => '>=', 'max' => '<='] as $suffix => $operator) {
            if (isset($filters[$prefix.'_'.$suffix])) {
                $query->whereRaw("({$expression}) {$operator} CAST(? AS NUMERIC)", [$filters[$prefix.'_'.$suffix]]);
            }
        }
    }

    public static function order(Builder $query, array $expressions, array $filters, string $default, string $direction = 'asc'): Builder
    {
        $expression = $expressions[$filters['sort'] ?? $default];
        $direction = ($filters['order'] ?? $direction) === 'desc' ? 'desc' : 'asc';

        // Coluna que nunca é nula dispensa o teste de nulo, e assim o índice dela serve à ordenação.
        if ($expression !== 'characters.name') {
            $query->orderByRaw("({$expression}) IS NULL ASC");
        }

        return $query->orderByRaw("({$expression}) {$direction}")
            ->orderBy($query->qualifyColumn('id'), $direction);
    }

    /**
     * Chave da ordem alfabética: o título que o site mostra (o inglês, quando existe; senão o
     * original), sem diferença entre maiúsculas e minúsculas e sem aspas ou sinais no começo.
     * Ordenar pelo original deixava "My Hero Academia" (Boku no Hero Academia) no B.
     */
    public static function displayTitle(string $table): string
    {
        return "LTRIM(LOWER(COALESCE(NULLIF(TRIM({$table}.title_english), ''), {$table}.title)), '\"''“”‘’«»¡¿([{<@#*.-–—_~!?')";
    }

    public static function year(string $table): string
    {
        return "COALESCE({$table}.season_year, CAST(SUBSTR(CAST({$table}.start_date AS TEXT), 1, 4) AS INTEGER))";
    }

    public static function values(mixed $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) ($value ?? ''))), fn ($item) => $item !== ''));
    }
}
