<?php

namespace App\Http\Requests;

use App\Models\Anime;
use App\Models\AnimeVideo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreAnimeVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', AnimeVideo::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'franchise_id' => ['required', 'integer'],
            'anime_video_type_id' => ['required', 'integer', 'exists:anime_video_types,id'],
            'anime_video_source_id' => ['required', 'integer', 'exists:anime_video_sources,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'url' => ['required', 'url', 'max:2048'],
            'thumbnail_url' => ['nullable', 'url', 'max:2048'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $franchiseId = (int) $this->input('franchise_id');

            if ($franchiseId <= 0) {
                return;
            }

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
