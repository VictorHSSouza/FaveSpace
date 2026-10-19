<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAnimeListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\AnimeList::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'anime_id' => [
                'required',
                'exists:animes,id',
                Rule::unique('anime_lists', 'anime_id')->where(
                    fn ($query) => $query->where('user_id', $this->user()->id)
                ),
            ],
            'status_id' => ['required', 'exists:anime_list_status,id'],
            'progress' => ['required', 'integer', 'min:0'],
            'score' => ['required', 'numeric', 'min:0', 'max:10', 'decimal:0,1'],
            'favorite' => ['required', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'review' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
