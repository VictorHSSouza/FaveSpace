<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVisibility;
use App\Rules\VideoSourceUrl;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAnimeVideoRequest extends FormRequest
{
    use ValidatesVisibility;

    protected function prepareForValidation(): void
    {
        if ($this->has('anime_video_source_id') && ! $this->has('url')) {
            $this->merge(['url' => $this->route('animeVideo')?->url]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('animeVideo'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->visibilityRules(false) + [
            'franchise_id' => ['sometimes', 'integer', 'exists:franchises,id'],
            'anime_video_type_id' => ['sometimes', 'integer', 'exists:anime_video_types,id'],
            'anime_video_source_id' => ['sometimes', 'integer', 'exists:anime_video_sources,id'],
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'url' => ['sometimes', 'url:http,https', 'max:2048', new VideoSourceUrl($this->input('anime_video_source_id', $this->route('animeVideo')?->anime_video_source_id))],
            'thumbnail_url' => ['nullable', 'url:http,https', 'max:2048'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }
}
