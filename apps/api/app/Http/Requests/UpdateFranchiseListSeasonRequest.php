<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVisibility;
use App\Rules\CompletionDate;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFranchiseListSeasonRequest extends FormRequest
{
    use ValidatesVisibility;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('franchiseList'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->visibilityRules(true) + [
            'tier_mode' => ['sometimes', 'in:automatic,manual'],
            'tier_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'status_id' => ['sometimes', 'nullable', 'exists:anime_list_status,id'],
            'progress' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'completed_at' => ['sometimes', 'nullable', new CompletionDate],
            'score' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10', 'decimal:0,1'],
            'review' => ['nullable', 'string', 'max:1000'],
            'review_is_public' => ['sometimes', 'boolean'],
        ];
    }
}
