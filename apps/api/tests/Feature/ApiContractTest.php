<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_openapi_cobre_rotas_e_metodos_da_api_e_exige_autenticacao_correspondente(): void
    {
        $document = json_decode(file_get_contents(base_path('openapi.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('3.0.3', $document['openapi']);
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $path = '/'.$route->uri();
                $this->assertArrayHasKey($path, $document['paths']);
                $this->assertArrayHasKey(strtolower($method), $document['paths'][$path]);
                if (in_array('auth:sanctum', $route->gatherMiddleware(), true)) {
                    $this->assertNotEmpty($document['paths'][$path][strtolower($method)]['security']);
                }
            }
        }
    }

    public function test_sem_login_toda_rota_protegida_responde_401_mesmo_sem_accept(): void
    {
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/') || ! in_array('auth:sanctum', $route->gatherMiddleware(), true)) {
                continue;
            }
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->call($method, $uri, server: ['HTTP_ACCEPT' => 'text/html']);
                // Parâmetro com formato próprio (UUID, categoria) não casa com "1": a rota nem é alcançada.
                if (in_array($response->status(), [404, 405], true)) {
                    continue;
                }
                $response->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
                $checked++;
            }
        }
        $this->assertGreaterThan(150, $checked);
    }

    public function test_catalogo_exige_a_permissao_de_ver_e_importar_exige_a_propria(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $catalog = [
            'anime', 'anime/search?q=Missing', 'anime/filters', 'anime/franchises', 'anime/franchises/search?q=Missing',
            'character', 'character/search?q=Missing', 'character/quotes', 'character/quotes/ranking',
        ];

        $this->actingAs(User::factory()->create(), 'sanctum');
        foreach ($catalog as $path) {
            $this->getJson('/api/v1/'.$path)->assertForbidden();
        }

        $member = User::factory()->create();
        $member->assignRole('user');
        $this->actingAs($member, 'sanctum');
        foreach ($catalog as $path) {
            $this->getJson('/api/v1/'.$path)->assertOk();
        }
        $this->postJson('/api/v1/anime/import', [])->assertForbidden();
        $this->postJson('/api/v1/character/import', [])->assertForbidden();
    }

    public function test_buscas_vazias_usam_envelope_paginado_consistente(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('user');
        $this->actingAs($user, 'sanctum');
        foreach (['anime/search', 'anime/franchises/search', 'character/search'] as $path) {
            $this->getJson('/api/v1/'.$path.'?q=Missing')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        }
    }

    public function test_cors_da_spa_aceita_somente_origens_configuradas(): void
    {
        $this->withHeaders(['Origin' => 'http://localhost:3000', 'Access-Control-Request-Method' => 'POST'])
            ->options('/api/v1/login')->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000')->assertHeader('Access-Control-Allow-Credentials', 'true');
        $denied = $this->withHeaders(['Origin' => 'https://untrusted.example', 'Access-Control-Request-Method' => 'POST'])
            ->options('/api/v1/login');
        $this->assertNotSame('https://untrusted.example', $denied->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $denied->headers->get('Access-Control-Allow-Origin'));
    }
}
