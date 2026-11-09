<?php

namespace Tests\Feature;

use App\Exceptions\AnimeProviderException;
use App\Services\AniListClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProviderRequestLimiterTest extends TestCase
{
    public function test_clientes_compartilham_orcamento_de_chamadas(): void
    {
        config(['services.anilist.requests_per_minute' => 1]);
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response(['data' => ['Page' => ['media' => []]]])]);
        app(AniListClient::class)->getAnimePage();
        try {
            app(AniListClient::class)->getAnimePage();
            $this->fail('Budget must be shared.');
        } catch (AnimeProviderException $exception) {
            $this->assertGreaterThan(0, $exception->retryAfter);
        }
        Http::assertSentCount(1);
        $this->travel(61)->seconds();
        app(AniListClient::class)->getAnimePage();
        Http::assertSentCount(2);
    }

    public function test_429_respeita_retry_after_sem_repetir_chamada(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response(['errors' => [['message' => 'Too Many Requests.']]], 429, ['Retry-After' => '90'])]);
        try {
            app(AniListClient::class)->getAnimePage();
            $this->fail('429 must be handled.');
        } catch (AnimeProviderException $exception) {
            $this->assertSame(90, $exception->retryAfter);
        }
        try {
            app(AniListClient::class)->getCharactersPage(1);
            $this->fail('Cooldown must apply to characters too.');
        } catch (AnimeProviderException $exception) {
            $this->assertGreaterThan(0, $exception->retryAfter);
        }
        Http::assertSentCount(1);
    }
}
