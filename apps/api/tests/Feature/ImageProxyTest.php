<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImageProxyTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PNG = "\x89PNG\r\n\x1a\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('user');
        $this->actingAs($user, 'sanctum');
    }

    public function test_covers_have_their_own_limit_and_do_not_use_up_reads(): void
    {
        Http::fake(['s4.anilist.co/*' => Http::response(self::PNG, 200, ['Content-Type' => 'image/png'])]);
        config(['api_limits.read' => 2, 'api_limits.media' => 3]);
        $cover = '/api/v1/media/image?url='.urlencode('https://s4.anilist.co/file/anilistcdn/media/anime/cover/large/b1.png');

        foreach (range(1, 3) as $request) {
            $this->get($cover)->assertOk();
        }
        $this->get($cover)->assertTooManyRequests()->assertHeader('Retry-After');
        // As capas não gastaram as leituras.
        $this->getJson('/api/v1/profile/me')->assertOk();
        $this->getJson('/api/v1/profile/me')->assertOk();
        $this->getJson('/api/v1/profile/me')->assertTooManyRequests();
    }

    public function test_catalog_images_are_relayed_with_cache_headers(): void
    {
        Http::fake(['s4.anilist.co/*' => Http::response(self::PNG, 200, ['Content-Type' => 'image/png'])]);

        $response = $this->get('/api/v1/media/image?url='.urlencode('https://s4.anilist.co/file/anilistcdn/character/large/b1.png'))->assertOk();

        $this->assertSame(self::PNG, $response->getContent());
        $response->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('max-age=86400', $response->headers->get('Cache-Control'));
    }

    public function test_only_https_catalog_hosts_are_allowed(): void
    {
        Http::fake();

        foreach ([
            'https://example.com/a.png',
            'http://s4.anilist.co/a.png',
            'https://s4.anilist.co.evil.test/a.png',
            'https://s4.anilist.co:8443/a.png',
            'https://user@s4.anilist.co/a.png',
            'https://127.0.0.1/a.png',
        ] as $url) {
            $this->getJson('/api/v1/media/image?url='.urlencode($url))->assertUnprocessable();
        }
        Http::assertNothingSent();
    }

    public function test_redirects_and_non_images_are_refused(): void
    {
        Http::fake([
            's4.anilist.co/redirect.png' => Http::response('', 302, ['Location' => 'http://169.254.169.254/']),
            's4.anilist.co/page.png' => Http::response('<html>', 200, ['Content-Type' => 'text/html']),
            's4.anilist.co/vector.svg' => Http::response('<svg/>', 200, ['Content-Type' => 'image/svg+xml']),
        ]);

        foreach (['redirect.png', 'page.png', 'vector.svg'] as $path) {
            $this->getJson('/api/v1/media/image?url='.urlencode("https://s4.anilist.co/{$path}"))->assertStatus(502);
        }
        Http::assertSentCount(3);
    }

    public function test_guests_cannot_use_the_proxy(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/media/image?url='.urlencode('https://s4.anilist.co/a.png'))->assertUnauthorized();
    }
}
