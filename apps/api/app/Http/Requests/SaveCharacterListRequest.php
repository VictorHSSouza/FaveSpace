<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVisibility;

class SaveCharacterListRequest extends FilterRequest
{
    use ValidatesVisibility;

    public function authorize(): bool
    {
        return $this->user()->can('character.view');
    }

    public function rules(): array
    {
        return $this->visibilityRules(true) + [
            'character_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'integer', 'min:1'],
            'score' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10', 'decimal:0,1'],
            'review' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'tier_mode' => ['sometimes', 'in:automatic,manual'], 'tier_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
