<?php

namespace App\Services;

use App\Exceptions\AnimeProviderException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class ProviderRequestLimiter
{
    public function acquire(string $provider): void
    {
        $key = 'provider:'.$provider;
        try {
            Cache::lock($key.':reservation', 5)->block(1, function () use ($key, $provider): void {
                $cooldown = (int) Cache::get($key.':cooldown', 0) - now()->timestamp;
                if ($cooldown > 0) {
                    throw new AnimeProviderException('Provider cooldown is active.', $cooldown);
                }
                $limit = max(1, (int) config('services.'.$provider.'.requests_per_minute', 30));
                if (RateLimiter::tooManyAttempts($key, $limit)) {
                    throw new AnimeProviderException('Provider request budget exhausted.', max(1, RateLimiter::availableIn($key)));
                }
                RateLimiter::hit($key, 60);
            });
        } catch (LockTimeoutException) {
            throw new AnimeProviderException('Provider reservation is busy.', 1);
        }
    }

    public function cooldown(string $provider, int $seconds): void
    {
        $seconds = max(1, min($seconds, 86400));
        Cache::lock('provider:'.$provider.':reservation', 5)->block(1, function () use ($provider, $seconds): void {
            $key = 'provider:'.$provider.':cooldown';
            $until = max((int) Cache::get($key, 0), now()->timestamp + $seconds);
            Cache::put($key, $until, $until - now()->timestamp);
        });
    }
}
