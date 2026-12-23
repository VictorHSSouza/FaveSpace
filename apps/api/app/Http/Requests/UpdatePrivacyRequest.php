<?php

namespace App\Http\Requests;

use App\ProfileVisibility;
use App\Visibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePrivacyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A combinação perfil × audiência é validada no serviço, depois de aplicar o perfil.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'visibility' => ['sometimes', Rule::enum(ProfileVisibility::class)],
            'default_visibility' => ['sometimes', Rule::enum(Visibility::class)],
            'favorites_visibility' => ['sometimes', Rule::enum(Visibility::class)],
            'apply_to_existing' => ['sometimes', 'boolean'],
            'show_spoilers' => ['sometimes', 'boolean'],
            'message_privacy' => ['sometimes', Rule::in(['everyone', 'following', 'nobody'])],
        ];
    }
}
