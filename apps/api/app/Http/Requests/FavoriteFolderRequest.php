<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FavoriteFolderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $folder = $this->route('favoriteFolder');
        abort_if($folder && $folder->user_id !== $this->user()->id, 404);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:100', Rule::unique('favorite_folders')->where('user_id', $this->user()->id)->ignore($this->route('favoriteFolder')?->id)]];
    }
}
