<?php

namespace App\Rules;

use App\Services\CompletionMoment;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/** Um dia (AAAA-MM-DD) ou um instante ISO 8601 com fuso, que não esteja no futuro. */
class CompletionDate implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $moment = CompletionMoment::parse($value);
        if ($moment === null) {
            $fail('The :attribute field must match the format Y-m-d or ISO 8601 with a time zone.');
        } elseif ($moment->isFuture()) {
            $fail('The :attribute field must be a date before or equal to today.');
        }
    }
}
