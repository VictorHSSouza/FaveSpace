<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class FilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $values = [];
        foreach ($this->all() as $key => $value) {
            if (is_string($value)) {
                $values[$key] = trim($value) === '' ? null : trim($value);
            }
        }
        $this->merge($values);
    }

    protected function paginationRules(): array
    {
        return ['page' => ['sometimes', 'nullable', 'integer', 'min:1']];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ([['year_from', 'year_to'], ['score_min', 'score_max'], ['episodes_min', 'episodes_max'], ['seasons_min', 'seasons_max'], ['favourites_min', 'favourites_max']] as [$min, $max]) {
                if (! $validator->errors()->hasAny([$min, $max]) && $this->filled($min) && $this->filled($max) && $this->input($min) > $this->input($max)) {
                    $validator->errors()->add($max, "The {$max} field must be greater than or equal to {$min}.");
                }
            }
        }];
    }

    public function filters(): array
    {
        return array_filter($this->validated(), fn ($value) => $value !== null && $value !== '');
    }
}
