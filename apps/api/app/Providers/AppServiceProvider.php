<?php

namespace App\Providers;

use App\Contracts\AnimeProvider;
use App\Contracts\CharacterProvider;
use App\Models\Anime;
use App\Models\Character;
use App\Models\User;
use App\Notifications\Channels\SocialDatabaseChannel;
use App\Services\AniListClient;
use App\Services\FeedEvents;
use App\Services\JikanClient;
use App\Services\MyAnimeListClient;
use App\Services\TmdbClient;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Notifications\Channels\DatabaseChannel;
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
        $this->app->bind(DatabaseChannel::class, SocialDatabaseChannel::class);
        $this->app->bind(
            AnimeProvider::class,
            function () {
                return match (config('services.anime.provider')) {
                    'mal' => app(MyAnimeListClient::class),
                    'jikan' => app(JikanClient::class),
                    'anilist' => app(AniListClient::class),
                    'tmdb' => app(TmdbClient::class),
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
                    'tmdb' => app(TmdbClient::class),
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
        FeedEvents::register();

        // Apelidos curtos no tipo das descrições, sem nomes de classe no banco. Sem
        // enforceMorphMap: as permissões do Spatie já guardam o nome da classe do usuário.
        Relation::morphMap([
            'anime' => Anime::class,
            'character' => Character::class,
        ]);

        $caBundle = base_path('cacert.pem');

        if (is_file($caBundle)) {
            Http::globalOptions([
                'verify' => $caBundle,
            ]);
        }

        RateLimiter::for('auth', function (Request $request) {
            return [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
                // Por conta: o identificador normalizado, para maiúsculas ou `@` não darem mais tentativas.
                Limit::perMinute(5)->by('account:'.hash('sha256', implode('|', User::loginIdentifier(self::loginInput($request))).'|'.$request->ip())),
            ];
        });

        // Entrar com o Google: ida, volta e o cadastro em duas etapas contam juntos, por IP.
        RateLimiter::for('google', fn (Request $request) => Limit::perMinute(20)->by('ip:'.$request->ip()));

        // Trocar a foto: 10 vezes por hora.
        RateLimiter::for('avatar', fn (Request $request) => Limit::perHour(10)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('account', fn (Request $request) => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip()));
        foreach (['read', 'media', 'search', 'social', 'profile', 'moderation', 'import'] as $limiter) {
            RateLimiter::for($limiter, fn (Request $request) => Limit::perMinute(max(1, (int) config('api_limits.'.$limiter)))->by($request->user()?->id ?: $request->ip()));
        }

        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('services.frontend_url'), '/').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));

    }

    /** O que foi digitado para entrar (`login`, ou `email` nas versões antigas); vazio se não for texto. */
    private static function loginInput(Request $request): string
    {
        $value = $request->input('login') ?? $request->input('email');

        return is_string($value) ? $value : '';
    }
}
