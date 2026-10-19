<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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
            'score' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10', 'decimal:0,1'],
            'favorite' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'review' => ['nullable', 'string', 'max:1000'],
            'review_is_public' => ['sometimes', 'boolean'],
            'reviews' => ['sometimes', 'array'],
            'reviews.*.id' => ['required', 'integer', 'exists:anime_list_reviews,id'],
            'reviews.*.is_public' => ['required', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->has('reviews')) {
                return;
            }

            $animeList = $this->route('animeList');
            $reviewIds = collect($this->input('reviews', []))->pluck('id')->filter();

            if ($reviewIds->isEmpty()) {
                return;
            }

            $ownedCount = $animeList->reviews()
                ->whereIn('id', $reviewIds)
                ->count();

            if ($ownedCount !== $reviewIds->unique()->count()) {
                $validator->errors()->add(
                    'reviews',
                    'One or more reviews do not belong to this anime list.'
                );
            }
        });
    }
}
