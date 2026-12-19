<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetAccountPassword;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StaffRolesTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_da_e_tira_moderador_e_o_historico_registra(): void
    {
        $admin = $this->member('admin');
        $person = $this->member('user', ['username' => 'ana_mod']);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/moderation/team', ['username' => '@Ana_Mod'])
            ->assertCreated()->assertJsonPath('data.roles', ['moderator']);
        $this->postJson('/api/v1/moderation/team', ['username' => 'ana_mod'])->assertCreated();
        $this->getJson('/api/v1/moderation/team')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.username', 'ana_mod');

        $this->deleteJson("/api/v1/moderation/team/{$person->id}")->assertOk()->assertJsonPath('data.roles', []);
        $this->assertFalse($person->fresh()->hasRole('moderator'));
        $this->assertTrue($person->fresh()->hasRole('user'));
        $this->assertSame(['role_granted', 'role_revoked'], $this->getJson('/api/v1/moderation/events')->assertOk()
            ->collect('data')->pluck('action')->reverse()->values()->all());

        $this->postJson('/api/v1/moderation/team', ['username' => 'ninguem'])->assertUnprocessable()->assertJsonValidationErrors('username');
        $person->forceFill(['suspended_at' => now()])->save();
        $this->postJson('/api/v1/moderation/team', ['username' => 'ana_mod'])->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    public function test_moderador_modera_mas_nao_mexe_no_catalogo_nos_papeis_nem_na_equipe(): void
    {
        $moderator = $this->member('moderator');
        $admin = $this->member('admin');
        $otherModerator = $this->member('moderator');
        $person = $this->member('user');

        $this->actingAs($moderator, 'sanctum');
        $this->getJson('/api/v1/moderation/reports')->assertOk();
        $this->getJson('/api/v1/moderation/challenges')->assertOk();
        $this->postJson('/api/v1/moderation/descriptions/import', [])->assertForbidden();
        $this->getJson('/api/v1/moderation/team')->assertForbidden();
        $this->postJson('/api/v1/moderation/team', ['username' => $person->username])->assertForbidden();

        $suspend = fn (User $target) => $this->patchJson("/api/v1/moderation/users/{$target->id}/suspension", ['suspended' => true, 'reason' => 'Teste']);
        $suspend($admin)->assertForbidden();
        $suspend($otherModerator)->assertForbidden();
        $suspend($person)->assertOk();

        $this->actingAs($admin, 'sanctum');
        $suspend($otherModerator)->assertOk();
    }

    public function test_conta_oficial_nasce_admin_confirmada_privada_e_fora_das_sugestoes(): void
    {
        Notification::fake();

        $this->artisan('users:create-admin', ['email' => 'Equipe@Example.com'])->assertSuccessful();
        $official = User::where('username', User::OFFICIAL_USERNAME)->firstOrFail();
        $this->assertSame('equipe@example.com', $official->email);
        $this->assertTrue($official->hasRole('admin'));
        $this->assertNotNull($official->email_verified_at);
        $this->assertNotNull($official->onboarded_at);
        $this->assertSame('private', $official->visibility);
        Notification::assertSentTo($official, ResetAccountPassword::class);

        $this->artisan('users:create-admin', ['email' => 'outro@example.com'])->assertFailed();
        $this->assertSame(1, User::where('username', User::OFFICIAL_USERNAME)->count());

        $viewer = $this->member('user');
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/me/suggestions')->assertOk()
            ->assertJsonMissing(['username' => User::OFFICIAL_USERNAME]);
    }

    public function test_comando_de_papeis_da_tira_e_nao_deixa_o_site_sem_admin(): void
    {
        $admin = $this->member('admin', ['username' => 'chefe']);
        $this->member('user', ['username' => 'bia']);

        $this->artisan('users:role', ['username' => '@bia', 'role' => 'editor'])->expectsOutput('@bia agora é editor.')->assertSuccessful();
        $this->assertTrue(User::where('username', 'bia')->first()->hasRole('editor'));
        $this->artisan('users:role', ['username' => 'bia', 'role' => 'editor', '--remove' => true])->assertSuccessful();
        $this->assertFalse(User::where('username', 'bia')->first()->hasRole('editor'));

        $this->artisan('users:role', ['username' => 'chefe', 'role' => 'admin', '--remove' => true])
            ->expectsOutput('The site needs at least one admin.')->assertFailed();
        $this->assertTrue($admin->fresh()->hasRole('admin'));
        $this->artisan('users:role', ['username' => 'bia', 'role' => 'user'])->assertFailed();
        $this->artisan('users:role', ['username' => 'ninguem', 'role' => 'admin'])->assertFailed();
    }

    /** @param array<string, mixed> $attributes */
    private function member(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role === 'user' ? 'user' : ['user', $role]);

        return $user;
    }
}
