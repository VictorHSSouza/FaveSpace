<?php

use App\Http\Controllers\TierSharePageController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Link compartilhável de uma tier list: prévia para redes sociais e redirecionamento ao site.
Route::get('/share/tiers/{token}', TierSharePageController::class)
    ->where('token', '[A-Za-z0-9]{20}')->middleware('throttle:read')->name('tier-share.page');
