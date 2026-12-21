<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\AccountDeletionController;
use App\Http\Controllers\Api\AccountSecurityController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmailChangeController;
use App\Http\Controllers\Api\LegalController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sem e-mail confirmado, a conta só vê a tela "Confirme seu e-mail": a sessão, reenviar o link,
 * trocar o endereço, aceitar os termos, sair e excluir a conta. O resto responde 403 com o código
 * `EMAIL_UNVERIFIED`, que a web reconhece.
 */
class EnsureEmailVerified
{
    /** @var array<class-string, list<string>|null> Ações liberadas; `null` libera o controller inteiro. */
    private const ALLOWED = [
        AuthController::class => ['logout', 'logoutAll'],
        AccountSecurityController::class => ['resendVerification', 'changePassword'],
        EmailChangeController::class => null,
        AccountDeletionController::class => ['store'],
        LegalController::class => ['accept'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->hasVerifiedEmail() || $this->allowed($request)) {
            return $next($request);
        }

        return response()->json(['message' => 'Your email address is not verified.', 'code' => 'EMAIL_UNVERIFIED'], 403);
    }

    private function allowed(Request $request): bool
    {
        $route = $request->route();
        if ($route->uri() === 'api/v1/user') {
            return true;
        }
        $controller = $route->getControllerClass();
        if (! $controller || ! array_key_exists($controller, self::ALLOWED)) {
            return false;
        }

        return self::ALLOWED[$controller] === null || in_array($route->getActionMethod(), self::ALLOWED[$controller], true);
    }
}
