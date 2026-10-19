<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'v1'], function () {
    Route::post('/register', [\App\Http\Controllers\Api\AuthController::class, 'register'])
        ->middleware('throttle:auth');
    Route::post('/login', [\App\Http\Controllers\Api\AuthController::class, 'login'])
        ->middleware('throttle:auth');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [\App\Http\Controllers\Api\AuthController::class, 'logout']);
        Route::get('/user', function (Request $request) {
            return $request->user();
        });

        Route::get('/profile/me', [\App\Http\Controllers\Api\ProfileController::class, 'me']);
        Route::put('/profile/me', [\App\Http\Controllers\Api\ProfileController::class, 'update']);
        Route::get('/profile/{user}', [\App\Http\Controllers\Api\ProfileController::class, 'show']);

        Route::post('/users/{user}/follow', [\App\Http\Controllers\Api\FollowController::class, 'follow']);
        Route::delete('/users/{user}/follow', [\App\Http\Controllers\Api\FollowController::class, 'unfollow']);
        Route::get('/users/{user}/followers', [\App\Http\Controllers\Api\FollowController::class, 'followers']);
        Route::get('/users/{user}/following', [\App\Http\Controllers\Api\FollowController::class, 'following']);

        Route::get('/feed', [\App\Http\Controllers\Api\FeedController::class, 'index']);

        Route::group(['prefix' => 'anime'], function () {
            Route::group(['prefix' => 'list'], function () {
                Route::get('/', [\App\Http\Controllers\Api\AnimeListController::class, 'index']);
                Route::post('/', [\App\Http\Controllers\Api\AnimeListController::class, 'store']);
                Route::put('/{animeList}', [\App\Http\Controllers\Api\AnimeListController::class, 'update']);
                Route::patch('/{animeList}', [\App\Http\Controllers\Api\AnimeListController::class, 'update']);
                Route::patch('/{animeList}/reviews/{review}', [\App\Http\Controllers\Api\AnimeListController::class, 'updateReviewVisibility']);
                Route::delete('/{animeList}/reviews/{review}', [\App\Http\Controllers\Api\AnimeListController::class, 'destroyReview']);
                Route::delete('/{animeList}', [\App\Http\Controllers\Api\AnimeListController::class, 'destroy']);
            });

            Route::get('/users/{user}/list', [\App\Http\Controllers\Api\AnimeListController::class, 'publicIndex']);

            Route::get('/', [\App\Http\Controllers\Api\AnimeController::class, 'index']);
            Route::get('/search', [\App\Http\Controllers\Api\AnimeController::class, 'search']);
            Route::get('/all', [\App\Http\Controllers\Api\AnimeController::class, 'all']);
            Route::post('/import', [\App\Http\Controllers\Api\AnimeController::class, 'import'])
                ->middleware(['permission:anime.import', 'throttle:import']);

            Route::group(['prefix' => 'videos'], function () {
                Route::get('/types', [\App\Http\Controllers\Api\AnimeVideoController::class, 'types']);
                Route::get('/sources', [\App\Http\Controllers\Api\AnimeVideoController::class, 'sources']);
                Route::get('/me', [\App\Http\Controllers\Api\AnimeVideoController::class, 'me']);
                Route::get('/', [\App\Http\Controllers\Api\AnimeVideoController::class, 'index']);
                Route::post('/', [\App\Http\Controllers\Api\AnimeVideoController::class, 'store']);
                Route::get('/{animeVideo}', [\App\Http\Controllers\Api\AnimeVideoController::class, 'show']);
                Route::put('/{animeVideo}', [\App\Http\Controllers\Api\AnimeVideoController::class, 'update']);
                Route::patch('/{animeVideo}', [\App\Http\Controllers\Api\AnimeVideoController::class, 'update']);
                Route::delete('/{animeVideo}', [\App\Http\Controllers\Api\AnimeVideoController::class, 'destroy']);
            });

            Route::group(['prefix' => 'franchises'], function () {
                Route::get('/search', [\App\Http\Controllers\Api\AnimeController::class, 'searchFranchises']);
                Route::get('/', [\App\Http\Controllers\Api\AnimeController::class, 'franchises']);
                Route::get('/{franchise}/videos', [\App\Http\Controllers\Api\AnimeVideoController::class, 'byFranchise']);
                Route::get('/{franchise}', [\App\Http\Controllers\Api\AnimeController::class, 'franchise']);
            });

            Route::get('/{anime}', [\App\Http\Controllers\Api\AnimeController::class, 'show']);
        })->middleware('permission:anime.view|anime.import');

        Route::group(['prefix' => 'character'], function () {
            Route::get('/', [\App\Http\Controllers\Api\CharacterController::class, 'index']);
            Route::get('/search', [\App\Http\Controllers\Api\CharacterController::class, 'search']);
            Route::get('/{character}', [\App\Http\Controllers\Api\CharacterController::class, 'show']);
            Route::post('/import', [\App\Http\Controllers\Api\CharacterController::class, 'import'])
                ->middleware(['permission:character.import', 'throttle:import']);
        })->middleware('permission:character.view|character.import');
    });
});
