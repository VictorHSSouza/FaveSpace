<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;
use App\Services\JikanClient;
use App\Services\MyAnimeListClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
        $this->app->bind(
            AnimeProvider::class,
            function () {
                return match (config('services.anime.provider')) {
                    'mal' => app(MyAnimeListClient::class),
                    'jikan' => app(JikanClient::class),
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
        //
    }
}
