<?php

namespace App\Providers;

use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;
use App\Services\AniListClient;
use App\Services\JikanClient;
use App\Services\MyAnimeListClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            AnimeProvider::class,
            function () {
                return match (config('services.anime.provider')) {
                    'mal' => app(MyAnimeListClient::class),
                    'jikan' => app(JikanClient::class),
                    'anilist' => app(AniListClient::class),
                    default => app(JikanClient::class),
                };
            }
        );

        $this->app->bind(
            CharacterProvider::class,
            function () {
                return match (config('services.anime.provider')) {
                    'mal' => app(MyAnimeListClient::class),
                    'jikan' => app(JikanClient::class),
                    'anilist' => app(AniListClient::class),
                    default => app(JikanClient::class),
                };
            }
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $caBundle = base_path('cacert.pem');

        if (is_file($caBundle)) {
            Http::globalOptions([
                'verify' => $caBundle,
            ]);
        }

        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('import', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });
    }
}

