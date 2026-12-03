<?php

namespace App\Http\Requests\Concerns;

use App\Models\AnimeVideo;
use App\Visibility;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesVisibility
{
    protected function visibilityRules(bool $reviews = false): array
    {
        $rules = ['visibility' => ['sometimes', Rule::enum(Visibility::class)]];
        if ($reviews) {
            $rules += [
                'review_visibility' => ['sometimes', Rule::enum(Visibility::class)],
                'review_is_public' => ['sometimes', 'boolean'],
                'history_visibility' => ['sometimes', Rule::enum(Visibility::class)],
                'expected_review_id' => ['present_with:review', 'nullable', 'integer', 'min:1'],
                'review_contains_spoilers' => ['sometimes', 'boolean'],
            ];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (['visibility' => 'is_public', 'review_visibility' => 'review_is_public'] as $field => $alias) {
                if ($this->has($field) && $this->has($alias) && ! $validator->errors()->hasAny([$field, $alias])) {
                    $legacy = $this->boolean($alias) ? 'public' : 'private';
                    if ($this->input($field) !== $legacy) {
                        $validator->errors()->add($field, 'Visibility conflicts with its legacy alias.');
                    }
                }
            }
            if ($this->route('animeVideo') instanceof AnimeVideo && $this->route('animeVideo')->user_id === null && in_array($this->input('visibility'), ['followers', 'friends', 'close_friends'], true)) {
                $validator->errors()->add('visibility', 'Relationship audiences require an owner.');
            }
        }];
    }
}
