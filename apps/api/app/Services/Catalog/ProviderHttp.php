<?php

namespace App\Services\Catalog;

use App\Exceptions\AnimeProviderException;
use App\Services\ProviderRequestLimiter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * GET em JSON para as fontes do catálogo, com o orçamento de pedidos compartilhado, uma nova
 * tentativa em falha de rede ou do servidor e a pausa pedida num 429.
 */
class ProviderHttp
{
    /**
     * Comandos longos (pareamento, download) esperam a próxima janela de pedidos em vez de parar.
     * Fica desligado nas requisições e nos jobs, que não devem ficar presos esperando.
     */
    public static bool $waitForBudget = false;

    public function __construct(private ProviderRequestLimiter $limiter) {}

    /**
     * @param  array<string, scalar|null>  $query
     * @param  array<string, string>  $headers
     * @return array<mixed>|null Nulo quando o item não existe (404).
     */
    public function get(string $provider, string $url, array $query = [], array $headers = []): ?array
    {
        $response = null;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->acquire($provider);
            try {
                $response = Http::connectTimeout(3)->timeout(20)->acceptJson()->withHeaders($headers)->get($url, $query);
            } catch (ConnectionException $exception) {
                if ($attempt === 1) {
                    throw $exception;
                }
                Sleep::for(200)->milliseconds();

                continue;
            }
            if ($response->status() === 429) {
                $retryAfter = max(1, (int) $response->header('Retry-After', '60'));
                $this->limiter->cooldown($provider, $retryAfter);
                throw new AnimeProviderException("Too Many Requests. {$provider} rate limit reached.", $retryAfter);
            }
            if (! $response->serverError() || $attempt === 1) {
                break;
            }
            Sleep::for(200)->milliseconds();
        }

        /** @var Response $response */
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new AnimeProviderException("{$provider} HTTP ".$response->status());
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new AnimeProviderException("{$provider} returned an invalid payload.");
        }

        return $data;
    }

    private function acquire(string $provider): void
    {
        for ($wait = 0; ; $wait++) {
            try {
                $this->limiter->acquire($provider);

                return;
            } catch (AnimeProviderException $exception) {
                if (! self::$waitForBudget || $wait >= 60) {
                    throw $exception;
                }
                Sleep::for(min(120, max(1, (int) $exception->retryAfter)))->seconds();
            }
        }
    }
}
