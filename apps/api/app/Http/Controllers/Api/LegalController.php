<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LegalController extends Controller
{
    /** Dados que as páginas de termos e privacidade mostram; públicos. */
    public function show(): JsonResponse
    {
        return response()->json(['data' => self::summary()]);
    }

    /** Aceita a versão atual. A versão vem da tela, para não aceitar uma que a pessoa não leu. */
    public function accept(Request $request): JsonResponse
    {
        $request->validate(['version' => ['required', 'string', Rule::in([config('legal.version')])]]);
        $request->user()->acceptTerms();

        return response()->json(['data' => ['terms_version' => $request->user()->terms_version, 'terms_accepted_at' => $request->user()->terms_accepted_at]]);
    }

    /** @return array{version: string, updated_at: string, minimum_age: int, responsible: string, contact_email: string|null} */
    public static function summary(): array
    {
        $email = config('legal.contact_email');

        return [
            'version' => (string) config('legal.version'),
            'updated_at' => (string) config('legal.updated_at'),
            'minimum_age' => (int) config('legal.minimum_age'),
            'responsible' => (string) config('legal.responsible'),
            'contact_email' => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
        ];
    }
}
