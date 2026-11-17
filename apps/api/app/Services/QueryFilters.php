<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;

class QueryFilters
{
    public static function text(Builder $query, array $columns, string $term): void
    {
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($term))).'%';
        $query->where(function (Builder $search) use ($columns, $pattern): void {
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

        return $query->orderByRaw("({$expression}) IS NULL ASC")
            ->orderByRaw("({$expression}) {$direction}")
            ->orderBy($query->qualifyColumn('id'), $direction);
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
