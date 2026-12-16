<?php

namespace Database\Seeders;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\Character;
use App\Models\FranchiseList;
use App\Models\User;
use App\Services\FranchiseListService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

class FrontendIntegrationSeeder extends Seeder
{
    public function run(): void
    {
        $database = (string) DB::connection()->getDatabaseName();
        if (! app()->environment('testing') || DB::getDriverName() !== 'sqlite' || ! str_starts_with(basename($database), 'favespace_integration_')) {
            throw new LogicException('Use APP_ENV=testing and an isolated favespace_integration_*.sqlite database.');
        }
        $this->call([RolesAndPermissionsSeeder::class, AnimeListStatusSeeder::class]);
        $owner = User::factory()->create(['username' => 'owner_test', 'email' => 'owner@integration.example.test', 'password' => 'integration-password123']);
        $member = User::factory()->create(['username' => 'member_test', 'email' => 'member@integration.example.test', 'password' => 'integration-password123']);
        $owner->assignRole('user');
        $member->assignRole('user');
        // Administrador, para a importação de descrições na moderação.
        $admin = User::factory()->create(['username' => 'admin_test', 'email' => 'admin@integration.example.test', 'password' => 'integration-password123']);
        $admin->assignRole('admin');
        $character = Character::factory()->create(['source' => 'jikan', 'name' => 'Integration character']);
        $anime = Anime::factory()->create(['source' => 'jikan', 'mal_id' => 990001, 'title' => 'Integration anime', 'type' => 'TV', 'start_date' => '2020-01-01']);
        // Um filme na mesma franquia, para a aba "Temporadas e extras".
        Anime::factory()->create(['source' => 'jikan', 'title' => 'Integration movie', 'type' => 'MOVIE', 'start_date' => '2021-01-01', 'franchise_id' => $anime->franchise_id]);
        // A continuação numa franquia própria (como um corte de config/franchise_splits.php), para "Franquias relacionadas".
        $sequel = Anime::factory()->create(['source' => 'jikan', 'title' => 'Integration sequel', 'type' => 'TV', 'start_date' => '2024-01-01']);
        DB::table('anime_relations')->insert(['anime_id' => $anime->id, 'related_anime_id' => $sequel->id, 'relation_type' => 'SEQUEL']);
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id, 'franchise_id' => $anime->franchise_id]);
        app(FranchiseListService::class)->createSeasonStubs($list);
        $list->reviews()->create(['review' => 'Initial opinion', 'visibility' => 'public']);
        // Contas de uma semana: conta nova só responde mensagens.
        User::query()->update(['created_at' => now()->subWeek()]);
        // Contas prontas: o primeiro acesso não se mete nos testes da interface.
        if (Schema::hasColumn('users', 'onboarded_at')) {
            User::query()->whereNull('onboarded_at')->update(['onboarded_at' => now()]);
        }
        // Conta nova, sem nome de usuário nem e-mail confirmado, para o primeiro acesso.
        User::factory()->unverified()->create(['name' => 'Nina Souza', 'email' => 'newcomer@integration.example.test', 'password' => 'integration-password123'])->assignRole('user');
        $this->command?->line(json_encode(['character_id' => $character->id, 'owner_id' => $owner->id, 'member_id' => $member->id, 'list_id' => $list->id, 'franchise_id' => $anime->franchise_id, 'related_franchise_id' => $sequel->franchise_id, 'completed_status_id' => AnimeListStatus::where('status', 'Completed')->value('id'), 'admin_id' => $admin->id, 'anime_mal_id' => $anime->mal_id], JSON_THROW_ON_ERROR));
    }
}
