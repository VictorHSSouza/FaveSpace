<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAnimeListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('animeList'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status_id' => ['sometimes', 'exists:anime_list_status,id'],
            'progress' => ['sometimes', 'integer', 'min:0'],
            'score' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'favorite' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'review' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
