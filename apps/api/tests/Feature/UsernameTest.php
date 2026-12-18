<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Usernames;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class UsernameTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $data = [])
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return $this->postJson('/api/v1/register', $data + [
            'name' => 'Ana Lima', 'username' => 'ana_lima', 'email' => 'ana@example.com', 'password' => 'password', 'password_confirmation' => 'password', 'accept_terms' => true, 'minimum_age' => true,
        ]);
    }

    public static function names(): array
    {
        return [
            'simples' => ['ana_lima', null], 'três caracteres' => ['ana', null], 'com @ e maiúsculas' => ['@Ana_Lima', null],
            'curto' => ['an', 'invalid'], 'longo' => [str_repeat('a', 21), 'invalid'], 'acento' => ['joão', 'invalid'],
            'hífen' => ['ana-lima', 'invalid'], 'espaço' => ['ana lima', 'invalid'], 'só números' => ['12345', 'invalid'],
            'quebra de linha' => ["ana\nlima", 'invalid'],
            'reservado' => ['Admin', 'reserved'], 'reservado com sublinhado' => ['_suporte_', 'reserved'], 'marca' => ['fave_space_br', 'reserved'],
        ];
    }

    #[DataProvider('names')]
    public function test_name_rules(string $name, ?string $problem): void
    {
        $this->assertSame($problem, Usernames::problem($name));
    }

    public function test_availability_works_without_an_account_and_ignores_case(): void
    {
        User::factory()->create(['username' => 'Marina']);

        $this->getJson('/api/v1/usernames/availability?username=@MARINA')->assertOk()
            ->assertExactJson(['data' => ['username' => 'marina', 'available' => false, 'reason' => 'taken']]);
        $this->getJson('/api/v1/usernames/availability?username=marina2')->assertJsonPath('data.available', true);
        $this->getJson('/api/v1/usernames/availability')->assertUnprocessable();
    }

    public function test_sign_up_stores_the_name_in_lowercase(): void
    {
        $this->register(['username' => 'Ana_Lima'])->assertCreated()
            ->assertJsonPath('user.username', 'ana_lima')->assertJsonPath('user.username_required', false);
    }

    public function test_sign_up_refuses_a_taken_or_missing_name(): void
    {
        User::factory()->create(['username' => 'ana']);
        $this->register(['username' => 'ANA'])->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
        foreach ([null, ''] as $missing) {
            $this->register(['username' => $missing])->assertUnprocessable()->assertJsonValidationErrors('username');
        }
        $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
        $this->register()->assertCreated()->assertJsonPath('user.username_required', false);
    }

    public function test_first_choice_works_before_the_email_is_verified_and_only_once(): void
    {
        // Conta de antes do nome obrigatório, num banco que ainda não rodou a migration.
        $this->allowMissingUsernames();
        $user = User::factory()->unverified()->create(['name' => 'João da Silva', 'username' => null]);
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/v1/me/username')->assertOk()
            ->assertExactJson(['data' => ['username' => null, 'next_change_at' => null, 'suggestion' => 'joao_da_silva']]);
        $this->putJson('/api/v1/me/username', ['username' => 'Joao'])->assertOk()
            ->assertExactJson(['data' => ['username' => 'joao', 'next_change_at' => null, 'suggestion' => null]]);

        $this->actingAs($user->fresh(), 'sanctum')->putJson('/api/v1/me/username', ['username' => 'outro'])->assertForbidden();
    }

    public function test_changing_waits_thirty_days_and_holds_the_previous_name(): void
    {
        $this->freezeSecond();
        $ana = User::factory()->create(['username' => 'ana']);
        $bia = User::factory()->create(['username' => 'bia']);

        $this->actingAs($ana, 'sanctum')->putJson('/api/v1/me/username', ['username' => 'ana_lima'])->assertOk()
            ->assertJsonPath('data.next_change_at', now()->addDays(30)->toISOString());
        $this->putJson('/api/v1/me/username', ['username' => 'ana_2'])->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->getJson('/api/v1/usernames/availability?username=ana')->assertJsonPath('data.available', true);

        $this->actingAs($bia, 'sanctum')->getJson('/api/v1/usernames/availability?username=ana')->assertJsonPath('data.reason', 'taken');
        $this->putJson('/api/v1/me/username', ['username' => 'ana'])->assertUnprocessable();

        $this->travel(31)->days();
        $this->putJson('/api/v1/me/username', ['username' => 'ana'])->assertOk()->assertJsonPath('data.username', 'ana');
        $this->assertDatabaseMissing('username_holds', ['username' => 'ana']);
    }

    public function test_going_back_to_the_held_name_does_not_restart_or_skip_the_wait(): void
    {
        $this->freezeSecond();
        $ana = User::factory()->create(['username' => 'ana']);
        $next = now()->addDays(30)->toISOString();
        $this->actingAs($ana, 'sanctum')->putJson('/api/v1/me/username', ['username' => 'ana_lima'])->assertOk();

        $this->travel(5)->days();
        $this->putJson('/api/v1/me/username', ['username' => 'ana'])->assertOk()->assertJsonPath('data.next_change_at', $next);
        $this->assertSame(0, DB::table('username_holds')->count());
        $this->putJson('/api/v1/me/username', ['username' => 'ana_lima'])->assertUnprocessable();
    }

    public function test_the_profile_form_follows_the_same_rules_and_cannot_erase_the_name(): void
    {
        $this->allowMissingUsernames();
        $user = User::factory()->create(['username' => null]);
        $this->actingAs($user, 'sanctum');
        $this->putJson('/api/v1/profile/me', ['name' => 'Ana', 'username' => null])->assertOk()->assertJsonPath('data.username', null);
        $this->putJson('/api/v1/profile/me', ['name' => 'Bia', 'username' => 'admin'])->assertUnprocessable();
        $this->assertSame('Ana', $user->fresh()->name);
        $this->putJson('/api/v1/profile/me', ['username' => 'Ana_Lima'])->assertOk()->assertJsonPath('data.username', 'ana_lima');
        $this->actingAs($user->fresh(), 'sanctum')->putJson('/api/v1/profile/me', ['username' => ''])->assertUnprocessable();
    }

    public function test_an_older_name_outside_the_rules_keeps_working_until_it_is_changed(): void
    {
        $user = User::factory()->create(['username' => 'Ana-Lima']);
        $this->actingAs($user, 'sanctum')->putJson('/api/v1/profile/me', ['username' => 'Ana-Lima', 'bio' => 'Oi'])->assertOk()
            ->assertJsonPath('data.username', 'Ana-Lima');
        $this->assertNull($user->fresh()->username_changed_at);
    }

    public function test_the_database_refuses_accounts_without_a_name(): void
    {
        $this->expectException(QueryException::class);
        User::factory()->create(['username' => null]);
    }

    public function test_the_migration_waits_until_every_account_has_a_name(): void
    {
        $this->allowMissingUsernames();
        User::factory()->create(['username' => null]);
        try {
            $this->migration()->up();
            $this->fail('Sem nome em todas as contas, a migration não roda.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('1 account(s) have no username', $exception->getMessage());
        }
        User::query()->update(['username' => 'ana']);
        $this->migration()->up();
        $this->expectException(QueryException::class);
        User::query()->update(['username' => null]);
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_23_100000_require_usernames.php');
    }

    private function allowMissingUsernames(): void
    {
        $this->migration()->down();
    }

    public function test_suggestions_are_always_available(): void
    {
        User::factory()->create(['username' => 'ana_lima']);
        $this->assertSame('bia', Usernames::suggest('Bia'));
        foreach (['Ana Lima', 'Admin', '桜', '42', 'Maria Aparecida dos Santos Oliveira', 'X'] as $name) {
            $this->assertNull(Usernames::problem(Usernames::suggest($name)), $name);
        }
    }
}
