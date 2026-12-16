<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\AccountSecurityController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ImageProxyController;
use App\Http\Controllers\Api\ImportRunController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OnboardingController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\UsernameController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

class EnforceApiLimits
{
    public function __construct(private ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            // Capas para a imagem da tier list: limite próprio, sem gastar o das leituras.
            if ($route->getControllerClass() === ImageProxyController::class) {
                return $this->throttle->handle($request, $next, 'media');
            }
            $additionalLimit = match (true) {
                $route->getActionMethod() === 'search' || $request->filled('q') || $request->filled('title') || $request->filled('name') => 'search',
                $request->is('api/v1/moderation/*') => 'moderation',
                default => null,
            };

            return $this->throttle->handle($request, function (Request $request) use ($additionalLimit, $next): Response {
                return $additionalLimit
                    ? $this->throttle->handle($request, $next, $additionalLimit) : $next($request);
            }, 'read');
        }
        $controller = $route->getControllerClass();
        if (in_array($controller, [AuthController::class, AccountSecurityController::class], true)) {
            return $next($request);
        }
        // Primeiro acesso: dá para escolher animes e pessoas antes de confirmar o e-mail.
        $onboarding = $controller === OnboardingController::class && $request->user()->onboarded_at === null;
        // A primeira escolha do nome de usuário vem antes de tudo; trocar depois exige o e-mail confirmado.
        $choosingUsername = $controller === UsernameController::class && $request->user()->username === null;
        // Marcar os próprios avisos como lidos não publica nada: também não espera a confirmação.
        $reading = $controller === NotificationController::class;
        abort_unless($onboarding || $choosingUsername || $reading || $request->user()->hasVerifiedEmail(), 403, 'Your email address is not verified.');
        $limiter = match (true) {
            $request->is('api/v1/moderation/*') => 'moderation',
            $controller === ImportRunController::class => 'import',
            default => 'social',
        };
        $operation = function (Request $request) use ($controller, $next): Response {
            return in_array($controller, [ProfileController::class, UsernameController::class], true)
                ? $this->throttle->handle($request, $next, 'profile') : $next($request);
        };

        return in_array('throttle:'.$limiter, $route->gatherMiddleware(), true)
            ? $operation($request) : $this->throttle->handle($request, $operation, $limiter);
    }
}
