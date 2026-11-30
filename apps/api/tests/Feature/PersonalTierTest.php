<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Character;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PersonalTierTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    private function login(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        $this->actingAs($u, 'sanctum');

        return $u;
    }

    #[TestWith([4, 'E'])] #[TestWith([5, 'D'])] #[TestWith([10, 'S'])] #[TestWith([0, 'F'])] #[TestWith([8.9, 'A'])] #[TestWith([null, null])]
    public function test_character_default_boundaries_and_optional_fields(?float $score, ?string $name): void
    {
        $this->login();
        $c = Character::factory()->create();
        $payload = ['character_id' => $c->id];
        if ($score !== null) {
            $payload['score'] = $score;
        }
        $r = $this->postJson('/api/v1/character/lists', $payload)->assertCreated()->assertJsonPath('data.score', fn ($value) => $score === null ? $value === null : (float) $value === $score)->assertJsonPath('data.tier_mode', 'automatic')->assertJsonCount(0, 'data.reviews');
        if ($name === null) {
            $r->assertJsonPath('data.tier', null);
        } else {
            $r->assertJsonPath('data.tier.name', $name);
        }
    }

    public function test_manual_tier_survives_score_and_setting_changes_then_returns_to_automatic(): void
    {
        $u = $this->login();
        $tiers = $this->getJson('/api/v1/me/tier-settings/character')->assertOk()->json('data.tiers');
        $id = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => 4, 'tier_mode' => 'manual', 'tier_id' => $tiers[0]['id']])->assertCreated()->assertJsonPath('data.tier.name', 'S')->json('data.id');
        $this->patchJson('/api/v1/character/lists/'.$id, ['score' => 1])->assertOk()->assertJsonPath('data.tier.name', 'S');
        $settings = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $settings['tiers'][0]['name'] = 'Excellent';
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $settings['revision'], 'tiers' => $settings['tiers']])->assertOk();
        $this->getJson('/api/v1/character/lists')->assertOk()->assertJsonPath('data.0.tier.name', 'Excellent');
        $this->patchJson('/api/v1/character/lists/'.$id, ['tier_mode' => 'automatic'])->assertOk()->assertJsonPath('data.tier.name', 'F');
    }

    public function test_configuration_reclassifies_only_its_category_and_blocks_stale_or_invalid_changes(): void
    {
        $this->login();
        $id = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => 4])->json('data.id');
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $s['tiers'][5]['minimum_score'] = 3;
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'], 'tiers' => $s['tiers']])->assertOk();
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'], 'tiers' => $s['tiers']])->assertConflict();
        $this->getJson('/api/v1/me/tier-settings/anime')->assertOk()->assertJsonPath('data.tiers.5.minimum_score', 4);
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $s['tiers'][6]['minimum_score'] = 3;
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'], 'tiers' => $s['tiers']])->assertUnprocessable();
    }

    public function test_manual_tier_cannot_be_deleted_and_another_users_tier_is_rejected(): void
    {
        $owner = $this->login();
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'tier_mode' => 'manual', 'tier_id' => $s['tiers'][0]['id']])->assertCreated();
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        array_shift($s['tiers']);
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'], 'tiers' => $s['tiers']])->assertUnprocessable();
        $this->login();
        $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'tier_mode' => 'manual', 'tier_id' => $s['tiers'][0]['id']])->assertUnprocessable();
    }

    public function test_position_and_sort_order_preserve_internal_order_in_both_directions(): void
    {
        $this->login();
        $ids = [];
        foreach ([9, 9, 4, null] as $score) {
            $ids[] = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => $score])->assertCreated()->json('data.id');
        }
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $this->patchJson('/api/v1/me/tier-settings/character/items/'.$ids[1].'/position', ['expected_revision' => $s['revision'], 'before_id' => $ids[0]])->assertOk();
        $this->getJson('/api/v1/character/lists?sort=tier&order=asc')->assertOk()->assertJsonPath('data.0.id', $ids[1])->assertJsonPath('data.1.id', $ids[0])->assertJsonPath('data.3.id', $ids[3]);
        $this->getJson('/api/v1/character/lists?sort=tier&order=desc')->assertOk()->assertJsonPath('data.0.id', $ids[2])->assertJsonPath('data.1.id', $ids[1])->assertJsonPath('data.3.id', $ids[3]);
        $this->patchJson('/api/v1/me/tier-settings/character/items/'.$ids[1].'/position', ['expected_revision' => $s['revision'], 'before_id' => null])->assertConflict();
    }

    public function test_season_score_changes_reclassify_parent_effective_score_and_manual_parent_is_preserved(): void
    {
        $this->login();
        $a = Anime::factory()->create();
        $r = $this->postJson('/api/v1/anime/lists', ['franchise_id' => $a->franchise_id])->assertCreated();
        $id = $r->json('data.id');
        $season = $r->json('data.seasons.0.id');
        $this->patchJson("/api/v1/anime/lists/{$id}/seasons/{$season}", ['score' => 4])->assertOk()->assertJsonPath('data.tier.name', 'E');
        $this->getJson('/api/v1/anime/lists?sort=tier')->assertOk()->assertJsonPath('data.0.tier.name', 'E');
        $this->patchJson('/api/v1/anime/lists/'.$id, ['score' => 9])->assertOk()->assertJsonPath('data.tier.name', 'S');
        $this->patchJson("/api/v1/anime/lists/{$id}/seasons/{$season}", ['score' => 1])->assertOk();
        $this->getJson('/api/v1/anime/lists')->assertOk()->assertJsonPath('data.0.tier.name', 'S');
    }
}
