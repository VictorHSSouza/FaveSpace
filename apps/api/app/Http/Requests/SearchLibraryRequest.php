<?php

namespace App\Http\Requests;

use App\Models\FranchiseList;
use App\Services\LibrarySearch;
use App\Visibility;
use Illuminate\Validation\Rule;

class SearchLibraryRequest extends FilterRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', FranchiseList::class);
    }

    public function rules(): array
    {
        $seasons = in_array($this->route()->getActionMethod(), ['seasons', 'publicSeasons'], true);

        return [
            ...$this->paginationRules(),
            'tier_id' => ['sometimes', 'integer', 'min:1'],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status_id' => ['sometimes', 'nullable', ...($this->input('status_id') === 'none' ? [Rule::in(['none'])] : ['integer', 'min:1'])],
            'score_min' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10'],
            'score_max' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10'],
            'franchise_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ...($seasons ? [
                'franchise_list_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
                'anime_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ] : [
                'visibility' => ['sometimes', 'nullable', Rule::enum(Visibility::class)],
                'favorite' => ['sometimes', 'nullable', 'boolean'],
            ]),
            'sort' => ['sometimes', 'nullable', Rule::in($seasons ? LibrarySearch::SEASON_SORTS : LibrarySearch::LIST_SORTS)],
            'order' => ['sometimes', 'nullable', Rule::in(['asc', 'desc'])],
            // `tier`: só o que a tier list desenha, 100 por página.
            'view' => ['sometimes', 'nullable', Rule::in(['tier', 'card'])],
        ];
    }
}
