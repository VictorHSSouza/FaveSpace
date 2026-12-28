<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVisibility;
use App\Models\FranchiseList;
use App\Rules\CompletionDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFranchiseListRequest extends FormRequest
{
    use ValidatesVisibility;

    public function authorize(): bool
    {
        return $this->user()->can('create', FranchiseList::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_diff_key($this->visibilityRules(true), ['expected_review_id' => true]) + [
            'franchise_id' => [
                'required',
                'integer',
                'exists:franchises,id',
                Rule::unique('franchise_lists', 'franchise_id')->where(
                    fn ($query) => $query->where('user_id', $this->user()->id)
                ),
            ],
            'tier_mode' => ['sometimes', 'in:automatic,manual'],
            'tier_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'status_id' => ['nullable', 'exists:anime_list_status,id'],
            'progress' => ['nullable', 'integer', 'min:0'],
            'score' => ['nullable', 'numeric', 'min:0', 'max:10', 'decimal:0,1'],
            'favorite' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'review' => ['nullable', 'string', 'max:1000'],
            'started_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'completed_at' => ['sometimes', 'nullable', new CompletionDate],
        ];
    }
}
