<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(User::active()->whereKey($request->user()->id)->exists(), 403, 'Account suspended.');

        return $next($request);
    }
}
