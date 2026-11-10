<?php

namespace Tests\Feature;

use App\Jobs\ImportCatalogPage;
use App\Models\Anime;
use App\Models\ImportRun;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QueuedImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_importacao_e_enfileirada_e_status_e_cancelamento_sao_do_solicitante(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Queue::fake([ImportCatalogPage::class]);
        $owner = User::factory()->create();
        $owner->assignRole('editor');
        $other = User::factory()->create();
        $other->assignRole('editor');
        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/anime/import')->assertStatus(202);
        $id = $response->json('data.id');
        Queue::assertPushed(ImportCatalogPage::class, fn ($job) => $job->runId === $id);
        $this->getJson("/api/v1/imports/{$id}")->assertOk()->assertJsonPath('data.status', 'queued');
        $this->actingAs($other, 'sanctum')->getJson("/api/v1/imports/{$id}")->assertForbidden();
        $this->deleteJson("/api/v1/imports/{$id}")->assertForbidden();
        $this->actingAs($owner, 'sanctum')->deleteJson("/api/v1/imports/{$id}")->assertOk()->assertJsonPath('data.status', 'cancelled');
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response([])]);
        (new ImportCatalogPage($id))->handle();
        Http::assertNothingSent();
    }

    public function test_job_concluido_nao_e_executado_novamente(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'anilist']);
        $owner = User::factory()->create();
        $owner->assignRole('editor');
        $run = ImportRun::create(['user_id' => $owner->id, 'source' => 'anilist', 'kind' => 'anime', 'parameters' => ['page' => 1, 'limit' => 3], 'status' => 'queued']);
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response(['data' => ['Page' => ['media' => []]]])]);
        $job = new ImportCatalogPage($run->id);
        $job->handle();
        $job->handle();
        $this->assertSame('completed', $run->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_job_429_reagenda_sem_avancar_cursor(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->create();
        $owner->assignRole('editor');
        $run = ImportRun::create(['user_id' => $owner->id, 'source' => 'anilist', 'kind' => 'anime', 'parameters' => [], 'status' => 'queued']);
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response([], 429, ['Retry-After' => '90'])]);
        $job = (new ImportCatalogPage($run->id))->withFakeQueueInteractions();
        $job->handle();
        $job->assertReleased(90);
        $this->assertSame('queued', $run->fresh()->status);
        $this->assertSame(1, $run->fresh()->next_page);
        Http::assertSentCount(1);
    }

    public function test_job_de_personagens_reinicia_da_proxima_pagina(): void
    {
        Queue::fake([ImportCatalogPage::class]);
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->create();
        $owner->assignRole('editor');
        Anime::factory()->create(['source' => 'anilist', 'external_id' => 10]);
        $run = ImportRun::create(['user_id' => $owner->id, 'source' => 'anilist', 'kind' => 'character', 'parameters' => ['external_id' => 10], 'status' => 'queued']);
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::sequence()
            ->push(['data' => ['Media' => ['characters' => ['edges' => [], 'pageInfo' => ['hasNextPage' => true]]]]])
            ->push(['data' => ['Media' => ['characters' => ['edges' => [], 'pageInfo' => ['hasNextPage' => false]]]]])]);
        $job = (new ImportCatalogPage($run->id))->withFakeQueueInteractions();
        $job->handle();
        Queue::assertPushed(ImportCatalogPage::class, fn ($next) => $next->runId === $run->id && $next->page === 2);
        $this->assertSame(2, $run->fresh()->next_page);
        (new ImportCatalogPage($run->id, 2))->handle();
        $this->assertSame('completed', $run->fresh()->status);
        Http::assertSent(fn ($request) => $request['variables']['page'] === 2);
        Http::assertSentCount(2);
    }

    public function test_job_reconfere_permissao_antes_de_consultar_provider(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->create();
        $run = ImportRun::create(['user_id' => $owner->id, 'source' => 'anilist', 'kind' => 'anime', 'parameters' => [], 'status' => 'queued']);
        Http::preventStrayRequests();
        Http::fake(['https://graphql.anilist.co' => Http::response([])]);
        (new ImportCatalogPage($run->id))->handle();
        $this->assertSame('failed', $run->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_producao_recusa_importacao_anilist_sem_autorizacao(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'anilist', 'services.anilist.public_use_approved' => false]);
        Queue::fake([ImportCatalogPage::class]);
        $owner = User::factory()->create();
        $owner->assignRole('editor');
        app()->instance('env', 'production');
        try {
            $this->actingAs($owner, 'sanctum')->postJson('/api/v1/anime/import')->assertStatus(503);
        } finally {
            app()->instance('env', 'testing');
        }
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('import_runs', 0);
    }
}
