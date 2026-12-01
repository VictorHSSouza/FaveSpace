<?php

namespace App\Http\Requests;

use App\Visibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * O Top de uma pessoa: limites que dependem do desafio (tamanho do grupo, quantas escolhas,
 * personagens permitidos) são conferidos no ChallengeService.
 */
class SaveChallengeEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'picks' => ['required', 'array', 'min:1', 'max:10'],
            'picks.*' => ['required', 'array:character_ids'],
            'picks.*.character_ids' => ['required', 'array', 'min:1', 'max:5'],
            'picks.*.character_ids.*' => ['required', 'integer', 'min:1'],
            'caption' => ['sometimes', 'nullable', 'string', 'max:280'],
            'visibility' => ['sometimes', Rule::enum(Visibility::class)],
        ];
    }
}
