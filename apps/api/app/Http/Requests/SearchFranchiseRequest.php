<?php

namespace App\Http\Requests;

use App\Services\CatalogSearch;
use Illuminate\Validation\Rule;

class SearchFranchiseRequest extends FilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'type' => ['sometimes', 'nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'season' => ['sometimes', 'nullable', 'string', 'max:20'],
            'season_year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:2100'],
            'year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:2100'],
            'year_from' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:2100'],
            'year_to' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:2100'],
            'score_min' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10'],
            'score_max' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10'],
            'episodes_min' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'episodes_max' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'seasons_min' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'seasons_max' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'genre' => ['sometimes', 'nullable', 'string', 'max:255'],
            'genres' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tag' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tags' => ['sometimes', 'nullable', 'string', 'max:500'],
            'studio' => ['sometimes', 'nullable', 'string', 'max:255'],
            'studios' => ['sometimes', 'nullable', 'string', 'max:500'],
            'genre_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'genre_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'tag_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'tag_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'studio_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'studio_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'sort' => ['sometimes', 'nullable', Rule::in(CatalogSearch::FRANCHISE_SORTS)],
            'order' => ['sometimes', 'nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
