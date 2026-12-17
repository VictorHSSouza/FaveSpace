<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_uploading_replacing_and_removing_the_photo(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $first = $this->postJson('/api/v1/me/avatar', ['image' => $this->png()])->assertOk()->json('data.avatar');
        $this->assertMatchesRegularExpression('#/api/v1/public/avatars/[A-Za-z0-9]{40}\.png$#', $first);
        $firstPath = DB::table('users')->where('id', $user->id)->value('avatar');
        Storage::disk('local')->assertExists($firstPath);
        $this->getJson('/api/v1/profile/me')->assertJsonPath('data.avatar', $first);
        $this->getJson('/api/v1/user')->assertJsonPath('avatar', $first);

        $image = $this->get(parse_url($first, PHP_URL_PATH))->assertOk();
        $this->assertSame('image/png', $image->headers->get('Content-Type'));
        $this->assertStringContainsString('immutable', $image->headers->get('Cache-Control'));

        $second = $this->postJson('/api/v1/me/avatar', ['image' => $this->png()])->assertOk()->json('data.avatar');
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($firstPath);
        $this->get(parse_url($first, PHP_URL_PATH))->assertNotFound();

        $secondPath = DB::table('users')->where('id', $user->id)->value('avatar');
        $this->deleteJson('/api/v1/me/avatar')->assertOk()->assertJsonPath('data.avatar', null);
        Storage::disk('local')->assertMissing($secondPath);
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('avatar'));
        $this->getJson('/api/v1/profile/me')->assertJsonPath('data.avatar', null);
    }

    public function test_browsers_without_webp_send_jpeg(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $url = $this->postJson('/api/v1/me/avatar', ['image' => $this->jpeg()])->assertOk()->json('data.avatar');

        $this->assertStringEndsWith('.jpg', $url);
        $this->assertSame('image/jpeg', $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->headers->get('Content-Type'));
    }

    public function test_only_the_cropped_square_is_accepted(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $fake = UploadedFile::fake()->createWithContent('foto.png', '<?php echo "não sou imagem";');

        foreach ([$fake, $this->png(300, 300), $this->png(512, 600), UploadedFile::fake()->create('foto.png', 2048, 'image/png')] as $image) {
            $this->postJson('/api/v1/me/avatar', ['image' => $image])->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        $this->postJson('/api/v1/me/avatar')->assertUnprocessable();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_links_to_other_sites_are_no_longer_accepted_but_old_ones_still_show(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['avatar' => 'https://example.com/antiga.png']);

        $this->actingAs($user, 'sanctum')->putJson('/api/v1/profile/me', ['avatar' => 'https://example.com/nova.png'])
            ->assertUnprocessable()->assertJsonValidationErrors('avatar');
        $this->getJson('/api/v1/profile/me')->assertJsonPath('data.avatar', 'https://example.com/antiga.png');

        $this->deleteJson('/api/v1/me/avatar')->assertOk();
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('avatar'));
    }

    public function test_photos_of_suspended_accounts_are_not_served(): void
    {
        $user = User::factory()->create();
        $url = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/avatar', ['image' => $this->png()])->json('data.avatar');
        $user->forceFill(['suspended_at' => now()])->save();

        $this->get(parse_url($url, PHP_URL_PATH))->assertNotFound();
        $this->get('/api/v1/public/avatars/'.str_repeat('a', 40).'.png')->assertNotFound();
    }

    public function test_changing_the_photo_is_limited_per_hour(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/me/avatar', ['image' => $this->png()])->assertOk();
        }

        $this->postJson('/api/v1/me/avatar', ['image' => $this->png()])->assertTooManyRequests();
        $this->assertCount(1, Storage::disk('local')->allFiles('avatars'), 'Cada troca apaga a anterior.');
    }

    /** Cabeçalho JPEG de 512×512: o que o tipo e as dimensões conferem. */
    private function jpeg(): UploadedFile
    {
        $segment = fn (string $marker, string $data) => "\xFF{$marker}".pack('n', strlen($data) + 2).$data;
        $bytes = "\xFF\xD8"
            .$segment("\xE0", "JFIF\0\x01\x01\0\0\x01\0\x01\0\0")
            .$segment("\xC0", "\x08".pack('nn', 512, 512)."\x03\x01\x11\0\x02\x11\0\x03\x11\0")
            ."\xFF\xD9";

        return UploadedFile::fake()->createWithContent('avatar.jpg', $bytes);
    }

    /** PNG válido montado à mão (os testes não dependem de GD). */
    private function png(int $width = 512, int $height = 512): UploadedFile
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $rows = str_repeat("\0".str_repeat("\x9A\xE6\x00", $width), $height);
        $bytes = "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress($rows))
            .$chunk('IEND', '');

        return UploadedFile::fake()->createWithContent('avatar.png', $bytes);
    }
}
