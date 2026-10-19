<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAnimeListReviewVisibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->route('franchiseList')) {
            return $this->user()->can('update', $this->route('franchiseList'));
        }

        return $this->user()->can('update', $this->route('animeList'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'is_public' => ['required', 'boolean'],
        ];
    }
}
