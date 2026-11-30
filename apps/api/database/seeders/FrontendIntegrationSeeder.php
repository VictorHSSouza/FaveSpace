<?php

namespace Database\Seeders;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\Character;
use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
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
        $owner = User::factory()->create(['email' => 'owner@integration.example.test', 'password' => 'integration-password123']);
        $member = User::factory()->create(['email' => 'member@integration.example.test', 'password' => 'integration-password123']);
        $owner->assignRole('user');
        $member->assignRole('user');
        $character = Character::factory()->create(['source' => 'jikan', 'name' => 'Integration character']);
        $anime = Anime::factory()->create(['source' => 'jikan', 'title' => 'Integration anime']);
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id, 'franchise_id' => $anime->franchise_id]);
        $list->reviews()->create(['review' => 'Initial opinion', 'visibility' => 'public']);
        $this->command?->line(json_encode(['character_id' => $character->id, 'owner_id' => $owner->id, 'member_id' => $member->id, 'list_id' => $list->id, 'completed_status_id' => AnimeListStatus::where('status', 'Completed')->value('id')], JSON_THROW_ON_ERROR));
    }
}
