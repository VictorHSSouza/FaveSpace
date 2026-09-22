<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'v1'], function () {
    Route::post('/register', [\App\Http\Controllers\Api\AuthController::class, 'register']);
    Route::post('/login', [\App\Http\Controllers\Api\AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [\App\Http\Controllers\Api\AuthController::class, 'logout']);
        Route::get('/user', function (Request $request) {
            return $request->user();
        });

        // Anime routes
        Route::group(['prefix' => 'anime'], function () {
            Route::get('/', [\App\Http\Controllers\Api\AnimeController::class, 'index']);
            Route::get('/search', [\App\Http\Controllers\Api\AnimeController::class, 'search']);
            Route::get('/{anime}', [\App\Http\Controllers\Api\AnimeController::class, 'show']);
            Route::post('/import', [\App\Http\Controllers\Api\AnimeController::class, 'import'])->middleware('permission:anime.import');
        })->middleware('permission:anime.view|anime.import');

        // Character routes
        Route::group(['prefix' => 'character'], function () {
            Route::get('/', [\App\Http\Controllers\Api\CharacterController::class, 'index']);
            Route::get('/search', [\App\Http\Controllers\Api\CharacterController::class, 'search']);
            Route::get('/{character}', [\App\Http\Controllers\Api\CharacterController::class, 'show']);
            Route::post('/import', [\App\Http\Controllers\Api\CharacterController::class, 'import'])->middleware('permission:character.import');
        })->middleware('permission:character.view|character.import');
    });
});