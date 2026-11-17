<?php

namespace App\Http\Requests;

class FilterOptionRequest extends FilterRequest
{
    public function rules(): array
    {
        return [...$this->paginationRules(), 'q' => ['sometimes', 'nullable', 'string', 'max:255']];
    }
}
