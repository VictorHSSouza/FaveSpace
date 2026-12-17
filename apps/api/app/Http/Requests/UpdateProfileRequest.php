<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVisibility;
use App\ProfileVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    use ValidatesVisibility;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['visibility' => ['sometimes', Rule::enum(ProfileVisibility::class)]] + [
            'name' => ['sometimes', 'string', 'max:255'],
            'username' => [
                // Formato, disponibilidade e prazo ficam em App\Services\Usernames. Não dá para apagar.
                'sometimes',
                Rule::requiredIf($this->user()->username !== null),
                'nullable',
                'string',
                'max:100',
            ],
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
            // A foto muda por POST/DELETE /me/avatar: link de imagem de outro site não é aceito.
            'avatar' => ['prohibited'],
        ];
    }
}
