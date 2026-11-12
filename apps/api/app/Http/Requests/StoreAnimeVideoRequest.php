<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVisibility;
use App\Models\AnimeVideo;
use App\Rules\VideoSourceUrl;
use Illuminate\Foundation\Http\FormRequest;

class StoreAnimeVideoRequest extends FormRequest
{
    use ValidatesVisibility;

    public function authorize(): bool
    {
        return $this->user()->can('create', AnimeVideo::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->visibilityRules(false) + [
            'franchise_id' => ['required', 'integer', 'exists:franchises,id'],
            'anime_video_type_id' => ['required', 'integer', 'exists:anime_video_types,id'],
            'anime_video_source_id' => ['required', 'integer', 'exists:anime_video_sources,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'url' => ['required', 'url:http,https', 'max:2048', new VideoSourceUrl($this->input('anime_video_source_id'))],
            'thumbnail_url' => ['nullable', 'url:http,https', 'max:2048'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }
}
