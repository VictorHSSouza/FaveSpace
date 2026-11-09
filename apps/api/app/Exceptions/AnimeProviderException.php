<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class AnimeProviderException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse|false
    {
        if (! $request->is('api/*')) {
            return false;
        }

        return response()->json([
            'message' => 'The anime provider is temporarily unavailable.',
        ], 503, $this->retryAfter !== null ? ['Retry-After' => (string) $this->retryAfter] : []);
    }
}
