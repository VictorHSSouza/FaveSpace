<?php

use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\TierSharePageController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Entrar com o Google: com sessão (o `state` do OAuth e o cadastro em duas etapas), sob /api para
// passar pelo mesmo proxy da API. Ver GoogleAuthController.
Route::prefix('api/v1/auth/google')->middleware('throttle:google')->group(function (): void {
    Route::get('/redirect', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
    Route::get('/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');
    Route::get('/pending', [GoogleAuthController::class, 'pending']);
    Route::post('/register', [GoogleAuthController::class, 'register']);
});

// Link compartilhável de uma tier list: prévia para redes sociais e redirecionamento ao site.
Route::get('/share/tiers/{token}', TierSharePageController::class)
    ->where('token', '[A-Za-z0-9]{20}')->middleware('throttle:read')->name('tier-share.page');
