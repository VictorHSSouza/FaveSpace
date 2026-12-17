<?php

namespace Tests\Feature;

use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\FranchiseList;
use App\Models\User;
use App\Notifications\AccountExportReady;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class AccountExportTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
    }

    public function test_requesting_downloading_and_waiting_a_day_for_the_next(): void
    {
        $ana = User::factory()->create(['name' => 'Ana']);
        $bia = User::factory()->create(['name' => 'Bia']);
        $ana->following()->attach($bia->id);
        $library = FranchiseList::factory()->create(['user_id' => $ana->id]);
        $season = AnimeList::factory()->create(['franchise_list_id' => $library->id]);
        AnimeListReview::factory()->create(['anime_list_id' => $season->id, 'review' => 'Ótima temporada.']);
        FranchiseList::factory()->create(['user_id' => $bia->id]);
        $this->actingAs($ana, 'sanctum');
        $this->getJson('/api/v1/me/export')->assertOk()->assertJsonPath('data.status', null)->assertJsonPath('data.can_request', true);
        $this->get('/api/v1/me/export/download')->assertNotFound();

        $this->postJson('/api/v1/me/export')->assertAccepted()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.can_request', false);
        Notification::assertSentTo($ana, AccountExportReady::class);
        $this->postJson('/api/v1/me/export')->assertTooManyRequests();

        $response = $this->get('/api/v1/me/export/download')->assertOk();
        $this->assertStringContainsString('favespace-dados-', $response->headers->get('Content-Disposition'));
        $file = tempnam(sys_get_temp_dir(), 'export');
        file_put_contents($file, $response->streamedContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $account = json_decode($zip->getFromName('conta.json'), true);
        $this->assertSame('Ana', $account['name']);
        $this->assertArrayNotHasKey('password', $account);
        $this->assertArrayNotHasKey('remember_token', $account);
        $this->assertSame('Bia', json_decode($zip->getFromName('pessoas.json'), true)['seguindo'][0]['name']);
        $library = json_decode($zip->getFromName('biblioteca.json'), true);
        $this->assertCount(1, $library['franchise_lists'], 'Only her own library.');
        $this->assertNotNull($library['franchise_lists'][0]['franchise_title']);
        $this->assertSame([$season->id], array_column($library['anime_lists'], 'id'));
        $this->assertSame('Ótima temporada.', $library['anime_list_reviews'][0]['review']);
        $this->assertNotFalse($zip->getFromName('mensagens.json'));
        $zip->close();
        unlink($file);

        // Outra pessoa não baixa o arquivo da Ana.
        $this->actingAs($bia, 'sanctum')->get('/api/v1/me/export/download')->assertNotFound();

        // Depois de 24 horas o arquivo vence e um novo pedido pode ser feito.
        $this->travel(25)->hours();
        $this->artisan('accounts:purge-deleted')->assertSuccessful();
        $this->actingAs($ana, 'sanctum')->getJson('/api/v1/me/export')->assertJsonPath('data.status', 'expired')->assertJsonPath('data.can_request', true);
        $this->get('/api/v1/me/export/download')->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles('exports'));
    }
}
