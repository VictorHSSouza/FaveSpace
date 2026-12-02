<?php

namespace Tests\Feature;

use App\Models\TierShare;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TierShareTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
    }

    public function test_publishing_creates_a_stable_link_and_republishing_keeps_it(): void
    {
        $user = $this->user('Marina Okada');

        $first = $this->actingAs($user, 'sanctum')->post('/api/v1/me/tier-shares/franchise', ['image' => $this->png()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.category', 'franchise')->json('data');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{20}$/', $first['token']);
        $this->assertStringEndsWith("/share/tiers/{$first['token']}", $first['share_url']);
        $this->assertStringEndsWith("/t/{$first['token']}", $first['app_url']);
        Storage::disk('local')->assertExists("tier-shares/{$first['token']}.png");

        $this->travel(5)->minutes();
        $second = $this->post('/api/v1/me/tier-shares/franchise', ['image' => $this->png()], ['Accept' => 'application/json'])
            ->assertOk()->json('data');
        $this->assertSame($first['token'], $second['token']);
        $this->assertNotSame($first['image_url'], $second['image_url']);
        $this->getJson('/api/v1/me/tier-shares')->assertJsonCount(1, 'data');
    }

    public function test_anyone_can_open_the_link_image_and_preview_page(): void
    {
        $share = $this->publish($this->user('Marina Okada'));
        $this->app['auth']->forgetGuards();

        $this->getJson("/api/v1/public/tier-shares/{$share->token}")->assertOk()
            ->assertJsonPath('data.owner.name', 'Marina Okada')
            ->assertJsonPath('data.views', 1);
        $this->get("/api/v1/public/tier-shares/{$share->token}/image")->assertOk()->assertHeader('Content-Type', 'image/png');

        $page = $this->get("/share/tiers/{$share->token}")->assertOk();
        $page->assertSee('<meta property="og:title" content="Tier list de animes de Marina Okada · FaveSpace">', false)
            ->assertSee('property="og:image"', false)
            ->assertSee('summary_large_image', false)
            ->assertSee("/t/{$share->token}", false);
    }

    public function test_only_png_images_of_a_reasonable_size_are_accepted(): void
    {
        $user = $this->user();
        $this->actingAs($user, 'sanctum');

        $this->post('/api/v1/me/tier-shares/franchise', ['image' => UploadedFile::fake()->createWithContent('a.jpg', "\xFF\xD8\xFF\xE0fake-jpeg")], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->post('/api/v1/me/tier-shares/franchise', ['image' => $this->png(100, 100)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->post('/api/v1/me/tier-shares/anime', ['image' => $this->png()], ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_disabling_or_suspension_takes_the_link_down(): void
    {
        $user = $this->user();
        $share = $this->publish($user);
        $other = $this->publish($this->user(), 'character');

        $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/me/tier-shares/franchise')->assertOk();
        Storage::disk('local')->assertMissing($share->image_path);
        $this->getJson("/api/v1/public/tier-shares/{$share->token}")->assertNotFound();
        $this->get("/share/tiers/{$share->token}")->assertNotFound();

        $other->user->forceFill(['suspended_at' => now()])->save();
        $this->getJson("/api/v1/public/tier-shares/{$other->token}")->assertNotFound();
        $this->get("/api/v1/public/tier-shares/{$other->token}/image")->assertNotFound();
    }

    private function user(string $name = 'Pessoa'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('user');

        return $user;
    }

    /** PNG de verdade (cinza, 1 bit), montado sem depender da extensão GD. */
    private function png(int $width = 1400, int $height = 900): UploadedFile
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $rows = str_repeat("\0".str_repeat("\0", (int) ceil($width / 8)), $height);
        $bytes = "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 1, 0, 0, 0, 0))
            .$chunk('IDAT', gzcompress($rows))
            .$chunk('IEND', '');

        return UploadedFile::fake()->createWithContent('tierlist.png', $bytes);
    }

    private function publish(User $user, string $category = 'franchise'): TierShare
    {
        $this->actingAs($user, 'sanctum')->post("/api/v1/me/tier-shares/{$category}", ['image' => $this->png()], ['Accept' => 'application/json'])->assertCreated();
        $this->app['auth']->forgetGuards();

        return TierShare::where('user_id', $user->id)->where('category', $category)->firstOrFail();
    }
}
