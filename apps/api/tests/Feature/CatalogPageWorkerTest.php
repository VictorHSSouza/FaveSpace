<?php

namespace Tests\Feature;

use App\Jobs\ImportCatalog;
use App\Jobs\ImportCatalogPage;
use App\Models\Anime;
use App\Models\ImportRun;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class CatalogPageWorkerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_worker_processa_25_paginas_sem_esgotar_tentativas(): void
    {
        $run = $this->runFixture();
        Http::fake(['https://graphql.anilist.co' => fn ($request) => Http::response([
            'data' => ['Media' => ['characters' => ['edges' => [], 'pageInfo' => ['hasNextPage' => $request['variables']['page'] < 25]]]],
        ])]);
        $this->freezeTime();
        ImportCatalogPage::enqueue($run->id, 1);
        foreach (range(1, 25) as $page) {
            $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0, '--tries' => 20])->assertExitCode(0);
            $this->assertSame($page + 1, $run->fresh()->next_page);
            $this->travel(3)->seconds();
        }
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        Http::assertSentCount(25);
    }

    public function test_mensagem_antiga_encaminha_cursor_atual_pelo_worker(): void
    {
        $run = $this->runFixture();
        $run->update(['next_page' => 7]);
        Http::fake(['https://graphql.anilist.co' => Http::response([
            'data' => ['Media' => ['characters' => ['edges' => [], 'pageInfo' => ['hasNextPage' => false]]]],
        ])]);
        ImportCatalog::dispatch($run->id)->onConnection('database')->beforeCommit();
        DB::table('jobs')->update(['attempts' => 25]);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertExitCode(0);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertExitCode(0);
        $this->assertSame('completed', $run->fresh()->status);
        Http::assertSent(fn ($request) => $request['variables']['page'] === 7);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_reentrega_e_falha_atrasada_nao_alteram_pagina_seguinte(): void
    {
        $run = $this->runFixture();
        Http::fake(['https://graphql.anilist.co' => Http::response([
            'data' => ['Media' => ['characters' => ['edges' => [], 'pageInfo' => ['hasNextPage' => true]]]],
        ])]);
        $job = new ImportCatalogPage($run->id, 1);
        $job->handle();
        $job->handle();
        $job->failed(new RuntimeException('Late failure'));
        $this->assertSame(2, $run->fresh()->next_page);
        $this->assertSame('queued', $run->fresh()->status);
        $this->assertDatabaseCount('jobs', 1);
        Http::assertSentCount(1);
    }

    public function test_falha_ao_enfileirar_proxima_pagina_reverte_cursor(): void
    {
        $run = $this->runFixture();
        config(['queue.connections.database.connection' => 'other_connection']);
        Http::fake(['https://graphql.anilist.co' => Http::response([
            'data' => ['Media' => ['characters' => ['edges' => [], 'pageInfo' => ['hasNextPage' => true]]]],
        ])]);
        try {
            (new ImportCatalogPage($run->id, 1))->handle();
            $this->fail('Mismatched queue connection must fail.');
        } catch (\InvalidArgumentException|\LogicException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }
        $this->assertSame(1, $run->fresh()->next_page);
        $this->assertSame(0, $run->fresh()->imported_count);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_cancelamento_durante_provider_preserva_estado_terminal_e_nao_enfileira_proxima_pagina(): void
    {
        $run = $this->runFixture();
        Http::fake(['https://graphql.anilist.co' => function () use ($run) {
            $run->update(['status' => 'cancelled']);

            return Http::response(['data' => ['Media' => ['characters' => ['edges' => [], 'pageInfo' => ['hasNextPage' => true]]]]]);
        }]);
        (new ImportCatalogPage($run->id, 1))->handle();
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertSame(1, $run->fresh()->next_page);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertSentCount(1);
    }

    public function test_worker_esgota_tentativas_da_pagina_e_registra_falha_terminal(): void
    {
        $run = $this->runFixture();
        $this->freezeTime();
        Http::fake(['https://graphql.anilist.co' => Http::response([], 429, ['Retry-After' => '1'])]);
        ImportCatalogPage::enqueue($run->id, 1);
        DB::table('jobs')->update(['attempts' => 19]);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertExitCode(0);
        $this->assertSame('queued', $run->fresh()->status);
        $this->travel(2)->seconds();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertExitCode(0);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame(1, $run->fresh()->next_page);
        $this->assertDatabaseCount('failed_jobs', 1);
        Http::assertSentCount(1);
    }

    public function test_entregas_intercaladas_da_mesma_pagina_avancam_e_enfileiram_uma_vez(): void
    {
        $run = $this->runFixture();
        $nested = false;
        Http::fake(['https://graphql.anilist.co' => function () use ($run, &$nested) {
            if (! $nested) {
                $nested = true;
                (new ImportCatalogPage($run->id, 1))->handle();
            }

            return Http::response(['data' => ['Media' => ['characters' => ['edges' => [], 'pageInfo' => ['hasNextPage' => true]]]]]);
        }]);
        (new ImportCatalogPage($run->id, 1))->handle();
        $this->assertSame(2, $run->fresh()->next_page);
        $this->assertDatabaseCount('jobs', 1);
        Http::assertSentCount(2);
    }

    private function runFixture(): ImportRun
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->create();
        $owner->assignRole('editor');
        Anime::factory()->create(['source' => 'anilist', 'external_id' => 10]);

        return ImportRun::create(['user_id' => $owner->id, 'source' => 'anilist', 'kind' => 'character', 'parameters' => ['external_id' => 10], 'status' => 'queued']);
    }
}
