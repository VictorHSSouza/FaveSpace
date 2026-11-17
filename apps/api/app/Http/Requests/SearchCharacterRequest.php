<?php

namespace App\Http\Requests;

use App\Services\CatalogSearch;
use Illuminate\Validation\Rule;

class SearchCharacterRequest extends FilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:50'],
            'age' => ['sometimes', 'nullable', 'string', 'max:50'],
            'blood_type' => ['sometimes', 'nullable', 'string', 'max:20'],
            'favourites_min' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'favourites_max' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'anime_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'franchise_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'role' => ['sometimes', 'nullable', 'string', 'max:50'],
            'sort' => ['sometimes', 'nullable', Rule::in(CatalogSearch::CHARACTER_SORTS)],
            'order' => ['sometimes', 'nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
