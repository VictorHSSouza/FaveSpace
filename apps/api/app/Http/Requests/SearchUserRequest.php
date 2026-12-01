<?php

namespace App\Http\Requests;

class SearchUserRequest extends FilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            'q' => ['required', 'string', 'max:100'],
        ];
    }
}
