<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVisibility;
use App\Visibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAnimeListReviewVisibilityRequest extends FormRequest
{
    use ValidatesVisibility;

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
        return ['visibility' => ['required_without:is_public', Rule::enum(Visibility::class)]] + [
            'is_public' => ['required_without:visibility', 'boolean'],
        ];
    }
}
