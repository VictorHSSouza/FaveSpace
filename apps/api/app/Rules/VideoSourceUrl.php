<?php

namespace App\Rules;

use App\Models\AnimeVideoSource;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class VideoSourceUrl implements ValidationRule
{
    public function __construct(private mixed $sourceId) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! is_scalar($this->sourceId) || filter_var($this->sourceId, FILTER_VALIDATE_INT) === false) {
            return;
        }
        $source = AnimeVideoSource::find($this->sourceId)?->name;
        $host = strtolower((string) parse_url($value, PHP_URL_HOST));
        $allowed = match ($source) {
            'youtube' => ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'],
            'tiktok' => ['tiktok.com', 'www.tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com'],
            default => null,
        };
        if ($allowed !== null && ! in_array($host, $allowed, true)) {
            $fail('The URL must match the selected video source.');
        }
    }
}
