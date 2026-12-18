<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserReportTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_reporting_a_profile_and_clearing_its_bio(): void
    {
        [$ana, $bia] = [$this->user(), $this->user(['bio' => 'Bio ofensiva'])];
        $this->actingAs($ana, 'sanctum');
        $this->postJson("/api/v1/users/{$ana->id}/reports", ['category' => 'bio'])->assertUnprocessable();
        $this->postJson("/api/v1/users/{$bia->id}/reports", ['category' => 'insulto'])->assertJsonValidationErrors('category');
        $id = $this->postJson("/api/v1/users/{$bia->id}/reports", ['category' => 'bio', 'reason' => 'Ofensa'])->assertCreated()->json('data.id');
        // Uma por pessoa: denunciar de novo devolve a mesma.
        $this->assertSame($id, $this->postJson("/api/v1/users/{$bia->id}/reports", ['category' => 'spam'])->json('data.id'));

        // Bia muda a bio depois: a moderação vê a que foi denunciada.
        $bia->forceFill(['bio' => 'Outra'])->save();
        $this->getJson('/api/v1/moderation/user-reports')->assertForbidden();
        $admin = $this->user();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'sanctum');
        $this->assertSame(['content' => 0, 'messages' => 0, 'profiles' => 1], $this->getJson('/api/v1/moderation/reports/open')->json('data'));
        $report = $this->getJson('/api/v1/moderation/user-reports?status=open')->assertOk()->json('data.0');
        $this->assertSame('Bio ofensiva', $report['snapshot']['bio']);
        $this->assertSame('bio', $report['category']);

        $this->patchJson("/api/v1/moderation/user-reports/{$id}", ['status' => 'dismissed', 'action' => 'clear_bio', 'reason' => 'x'])->assertUnprocessable();
        $this->patchJson("/api/v1/moderation/user-reports/{$id}", ['status' => 'resolved', 'action' => 'clear_bio', 'reason' => 'Bio ofensiva'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertNull($bia->fresh()->bio);
        $this->assertSame(['report_resolved', 'content_hidden'], DB::table('moderation_events')->orderBy('id')->pluck('action')->all());
        $this->assertSame([], $this->getJson('/api/v1/moderation/user-reports?status=open')->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/moderation/user-reports?status=closed')->json('data'));
    }

    public function test_blocked_or_suspended_profiles_cannot_be_reported(): void
    {
        [$ana, $bia, $caio] = [$this->user(), $this->user(), $this->user(['suspended_at' => now()])];
        DB::table('user_blocks')->insert(['blocker_id' => $bia->id, 'blocked_id' => $ana->id, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($ana, 'sanctum');
        $this->postJson("/api/v1/users/{$bia->id}/reports", ['category' => 'photo'])->assertNotFound();
        $this->postJson("/api/v1/users/{$caio->id}/reports", ['category' => 'photo'])->assertNotFound();
    }

    private function user(array $attributes = []): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), ...$attributes]);
        $user->assignRole('user');

        return $user;
    }
}
