<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KeepOnlyAccountTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_keeps_one_account_with_its_library_and_the_catalog_and_drops_the_rest(): void
    {
        Storage::fake('local');
        $kept = User::factory()->create(['email' => 'eu@example.test', 'avatar' => 'avatars/eu.webp']);
        $other = User::factory()->create(['avatar' => 'avatars/outro.webp']);
        Storage::disk('local')->put('avatars/outro.webp', 'x');
        $mine = FranchiseList::factory()->create(['user_id' => $kept->id]);
        FranchiseList::factory()->create(['user_id' => $other->id]);
        $animes = Anime::count();
        DB::table('follows')->insert(['follower_id' => $other->id, 'following_id' => $kept->id]);
        $kept->createToken('phone');
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => 0, 'created_at' => 0]);
        DB::table('password_reset_tokens')->insert(['email' => $other->email, 'token' => 'x']);
        $this->useDatabaseNamed('favespace_copia');

        $this->artisan('accounts:keep-only', ['email' => 'EU@example.test', '--database' => 'favespace_copia'])
            ->expectsOutputToContain('1 outras apagadas')
            ->expectsOutput('arquivo: avatars/eu.webp')
            ->assertSuccessful();

        $this->assertSame([$kept->id], User::pluck('id')->all());
        $this->assertModelExists($mine);
        $this->assertSame(1, FranchiseList::count());
        $this->assertSame($animes, Anime::count());
        $this->assertSame(0, DB::table('follows')->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertFalse(Hash::check('password', $kept->fresh()->password));
        // Os arquivos do disco são os do site em uso: ficam.
        Storage::disk('local')->assertExists('avatars/outro.webp');
    }

    public function test_refuses_a_database_that_is_not_a_copy(): void
    {
        $kept = User::factory()->create();
        $other = User::factory()->create();

        $this->useDatabaseNamed('favespace');
        $this->artisan('accounts:keep-only', ['email' => $kept->email, '--database' => 'favespace'])->assertFailed();

        $this->useDatabaseNamed('favespace_copia');
        $this->artisan('accounts:keep-only', ['email' => $kept->email, '--database' => 'outro_copia'])->assertFailed();
        $this->artisan('accounts:keep-only', ['email' => 'ninguem@example.test', '--database' => 'favespace_copia'])->assertFailed();

        $this->assertModelExists($other);
    }

    /** Só o nome na configuração: a conexão aberta continua a do teste. */
    private function useDatabaseNamed(string $name): void
    {
        config(['database.connections.'.config('database.default').'.database' => $name]);
    }
}
