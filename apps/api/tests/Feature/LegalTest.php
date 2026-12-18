<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LegalTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_pages_get_the_version_and_the_contact_from_the_configuration(): void
    {
        config(['legal.contact_email' => null]);
        $this->getJson('/api/v1/public/legal')->assertOk()
            ->assertJsonPath('data.version', config('legal.version'))
            ->assertJsonPath('data.minimum_age', 13)
            ->assertJsonPath('data.responsible', 'Equipe FaveSpace')
            ->assertJsonPath('data.contact_email', null);

        config(['legal.contact_email' => 'contato@example.com']);
        $this->getJson('/api/v1/public/legal')->assertJsonPath('data.contact_email', 'contato@example.com');
        config(['legal.contact_email' => 'not an e-mail']);
        $this->getJson('/api/v1/public/legal')->assertJsonPath('data.contact_email', null);
    }

    public function test_signing_up_needs_the_terms_and_the_minimum_age(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $data = ['name' => 'Ana', 'username' => 'ana_lima', 'email' => 'ana@example.com', 'password' => 'password', 'password_confirmation' => 'password'];

        $this->postJson('/api/v1/register', $data)->assertJsonValidationErrors(['accept_terms', 'minimum_age']);
        $this->postJson('/api/v1/register', $data + ['accept_terms' => true, 'minimum_age' => false])->assertJsonValidationErrors('minimum_age');

        $this->postJson('/api/v1/register', $data + ['accept_terms' => true, 'minimum_age' => true])->assertCreated()
            ->assertJsonPath('user.terms_required', false)
            ->assertJsonPath('user.terms_version', config('legal.version'));
    }

    public function test_existing_accounts_and_new_versions_ask_again(): void
    {
        $user = User::factory()->create(['terms_version' => null, 'terms_accepted_at' => null]);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/user')->assertJsonPath('terms_required', true);

        $this->postJson('/api/v1/me/terms', ['version' => '2000-01-01'])->assertJsonValidationErrors('version');
        $this->postJson('/api/v1/me/terms', ['version' => config('legal.version')])->assertOk();
        $this->getJson('/api/v1/user')->assertJsonPath('terms_required', false);

        // Versão nova nos termos: pede de novo.
        config(['legal.version' => '2099-01-01']);
        $this->getJson('/api/v1/user')->assertJsonPath('terms_required', true);
    }
}
