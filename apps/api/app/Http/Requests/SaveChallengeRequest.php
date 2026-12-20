<?php

namespace App\Http\Requests;

use App\Models\Challenge;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Criar ou editar um desafio pela moderação (no PATCH, todos os campos são opcionais). */
class SaveChallengeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('challenges.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'min:3', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'group_size' => [$required, 'integer', 'between:1,5'],
            'max_picks' => ['sometimes', 'integer', 'between:1,10'],
            'status' => ['sometimes', Rule::in(Challenge::STATUSES)],
            'featured' => ['sometimes', 'boolean'],
            'rejection_reason' => ['sometimes', 'nullable', 'string', 'max:300'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
            'scope' => ['sometimes', 'nullable', 'array:franchise_ids'],
            'scope.franchise_ids' => ['sometimes', 'array', 'max:50'],
            'scope.franchise_ids.*' => ['integer', 'exists:franchises,id'],
        ];
    }
}
