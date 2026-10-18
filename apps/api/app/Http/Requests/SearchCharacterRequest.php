<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchCharacterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:50'],
            'age' => ['sometimes', 'nullable', 'string', 'max:50'],
            'blood_type' => ['sometimes', 'nullable', 'string', 'max:20'],
            'favourites_min' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'favourites_max' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'anime_id' => ['sometimes', 'nullable', 'integer', 'exists:animes,id'],
            'role' => ['sometimes', 'nullable', 'string', 'max:50'],
            'sort' => ['sometimes', 'nullable', Rule::in(['name', 'favourites', 'created_at'])],
            'order' => ['sometimes', 'nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return $this->validated();
    }
}
