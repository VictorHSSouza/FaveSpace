<?php

namespace App\Http\Requests;

use App\Models\Anime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateAnimeVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('animeVideo'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'franchise_id' => ['sometimes', 'integer'],
            'anime_video_type_id' => ['sometimes', 'integer', 'exists:anime_video_types,id'],
            'anime_video_source_id' => ['sometimes', 'integer', 'exists:anime_video_sources,id'],
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'url' => ['sometimes', 'url', 'max:2048'],
            'thumbnail_url' => ['nullable', 'url', 'max:2048'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->filled('franchise_id')) {
                return;
            }

            $franchiseId = (int) $this->input('franchise_id');

            $root = Anime::forActiveProvider()
                ->where('id', $franchiseId)
                ->whereColumn('id', 'franchise_id')
                ->exists();

            if (! $root) {
                $validator->errors()->add('franchise_id', 'The selected franchise is invalid.');
            }
        });
    }
}
