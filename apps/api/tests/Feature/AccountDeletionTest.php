<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
    }

    public function test_deleting_hides_the_account_and_logging_in_within_the_grace_period_cancels(): void
    {
        $ana = $this->user();
        $token = $ana->createToken('phone')->plainTextToken;

        $this->actingAs($ana, 'sanctum')->postJson('/api/v1/me/deletion', ['current_password' => 'wrong', 'confirmation' => 'excluir minha conta'])
            ->assertJsonValidationErrors('current_password');
        $this->postJson('/api/v1/me/deletion', ['current_password' => 'password', 'confirmation' => 'excluir'])
            ->assertJsonValidationErrors('confirmation');
        $deletesAt = $this->postJson('/api/v1/me/deletion', ['current_password' => 'password', 'confirmation' => ' Excluir minha conta '])
            ->assertAccepted()->json('data.deletes_at');
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), Carbon::parse($deletesAt)->getTimestamp(), 60);

        $ana->refresh();
        $this->assertTrue($ana->isPendingDeletion());
        $this->assertSame(0, $ana->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/user')->assertUnauthorized();
        $this->actingAs($this->user(), 'sanctum')->getJson("/api/v1/profile/{$ana->id}")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/login', ['email' => $ana->email, 'password' => 'password', 'device_name' => 'phone'])
            ->assertOk()->assertJsonPath('deletion_cancelled', true);
        $ana->refresh();
        $this->assertNull($ana->suspended_at);
        $this->assertNull($ana->deletion_requested_at);
    }

    public function test_admins_cannot_delete_themselves_here(): void
    {
        $admin = $this->user();
        $admin->assignRole('admin');

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/me/deletion', ['current_password' => 'password', 'confirmation' => 'excluir minha conta'])
            ->assertUnprocessable();
        $this->assertNull($admin->fresh()->deletion_requested_at);
    }

    public function test_suspending_a_pending_account_keeps_it_out_and_stops_the_deletion(): void
    {
        $ana = $this->user();
        $ana->requestDeletion();
        $admin = $this->user();
        $admin->assignRole('admin');

        $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/moderation/users/{$ana->id}/suspension", ['suspended' => true, 'reason' => 'Spam'])
            ->assertOk()->assertJsonPath('data.suspended', true);
        $ana->refresh();
        $this->assertFalse($ana->isPendingDeletion());
        $this->assertNotNull($ana->suspended_at);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/login', ['email' => $ana->email, 'password' => 'password'])->assertForbidden();
    }

    public function test_purging_after_the_grace_period_removes_the_account_and_its_files(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $bia->following()->attach($ana->id);
        $this->actingAs($ana, 'sanctum')->postJson('/api/v1/me/avatar', ['image' => UploadedFile::fake()->createWithContent('a.png', $this->png())])->assertOk();
        $avatar = DB::table('users')->where('id', $ana->id)->value('avatar');
        Storage::disk('local')->put("exports/{$ana->id}/old.zip", 'zip');
        $ana->notifications()->create(['id' => (string) str()->uuid(), 'type' => 'test', 'data' => []]);

        $ana->requestDeletion();
        $this->artisan('accounts:purge-deleted')->assertSuccessful();
        $this->assertNotNull(User::find($ana->id), 'Still inside the grace period.');

        $this->travel(31)->days();
        $this->artisan('accounts:purge-deleted')->assertSuccessful();
        $this->assertNull(User::find($ana->id));
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $ana->id)->count());
        Storage::disk('local')->assertMissing($avatar);
        Storage::disk('local')->assertMissing("exports/{$ana->id}/old.zip");
        $this->assertNotNull(User::find($bia->id));
    }

    private function user(): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'created_at' => now()->subWeek()]);
        $user->assignRole('user');

        return $user;
    }

    /** PNG de 512×512 de uma cor só. */
    private function png(): string
    {
        $row = "\0".str_repeat("\x80\x40\x20", 512);
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 512, 512, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress(str_repeat($row, 512))).$chunk('IEND', '');
    }
}
