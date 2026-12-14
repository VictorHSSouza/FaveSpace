<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Character;
use App\Models\TierTemplate;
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

    public function test_removing_a_tier_can_release_its_pinned_entries(): void
    {
        $this->login();
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $scored = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => 1, 'tier_mode' => 'manual', 'tier_id' => $s['tiers'][1]['id']])->json('data.id');
        $unscored = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'tier_mode' => 'manual', 'tier_id' => $s['tiers'][1]['id']])->json('data.id');
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $scale = ['expected_revision' => $s['revision'], 'tiers' => [
            ['id' => $s['tiers'][0]['id'], 'name' => 'Amei', 'minimum_score' => 8],
            ['name' => 'Gostei', 'minimum_score' => 5],
            ['id' => $s['tiers'][6]['id'], 'name' => 'Não gostei', 'minimum_score' => 0],
        ]];

        $this->putJson('/api/v1/me/tier-settings/character', $scale)->assertUnprocessable()
            ->assertJsonPath('errors.tiers.0', 'Mova os itens fixados à mão antes de remover o tier deles.');
        $this->putJson('/api/v1/me/tier-settings/character', $scale + ['release_pinned' => true])->assertOk()->assertJsonCount(3, 'data.tiers');
        $entries = collect($this->getJson('/api/v1/character/lists')->json('data'))->keyBy('id');
        $this->assertSame(['automatic', 'Não gostei'], [$entries[$scored]['tier_mode'], $entries[$scored]['tier']['name']]);
        $this->assertSame(['automatic', null], [$entries[$unscored]['tier_mode'], $entries[$unscored]['tier']]);
    }

    public function test_an_entry_can_be_dropped_into_another_tier_and_returned_to_automatic(): void
    {
        $this->login();
        $ids = [];
        foreach ([9, 9, 4] as $score) {
            $ids[] = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => $score])->json('data.id');
        }
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $top = $s['tiers'][0]['id'];
        $path = '/api/v1/me/tier-settings/character/items/'.$ids[2].'/position';
        $revision = $this->patchJson($path, ['expected_revision' => $s['revision'], 'tier_id' => $top, 'before_id' => $ids[1]])->assertOk()->json('data.revision');
        $list = fn () => collect($this->getJson('/api/v1/character/lists?sort=tier&order=asc')->json('data'));
        $this->assertSame([$ids[0], $ids[2], $ids[1]], $list()->pluck('id')->all());
        $this->assertSame('manual', $list()->firstWhere('id', $ids[2])['tier_mode']);

        $revision = $this->patchJson($path, ['expected_revision' => $revision, 'tier_mode' => 'automatic', 'before_id' => null])->assertOk()->json('data.revision');
        $this->assertSame(['automatic', 'E'], [$list()->firstWhere('id', $ids[2])['tier_mode'], $list()->firstWhere('id', $ids[2])['tier']['name']]);

        $this->login();
        $foreign = $this->getJson('/api/v1/me/tier-settings/character')->json('data.tiers.0.id');
        $own = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => 4])->json('data.id');
        $revision = $this->getJson('/api/v1/me/tier-settings/character')->json('data.revision');
        $this->patchJson("/api/v1/me/tier-settings/character/items/{$own}/position", ['expected_revision' => $revision, 'tier_id' => $top, 'before_id' => null])->assertUnprocessable();
        $this->patchJson($path, ['expected_revision' => $revision, 'tier_id' => $foreign, 'before_id' => null])->assertNotFound();
    }

    public function test_a_custom_scale_with_more_tiers_and_own_names_reclassifies_entries(): void
    {
        $this->login();
        $id = $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => 9.6])->json('data.id');
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $tiers = array_map(fn ($minimum) => ['name' => "Faixa {$minimum}", 'minimum_score' => $minimum], [9.5, 9, 8, 7, 6, 5, 4, 3, 2, 0]);
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'], 'tiers' => $tiers])->assertOk()->assertJsonCount(10, 'data.tiers')->assertJsonPath('data.tiers.0.name', 'Faixa 9.5');
        $this->getJson('/api/v1/character/lists')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.tier.name', 'Faixa 9.5');
    }

    public function test_each_tier_keeps_its_chosen_color_or_none(): void
    {
        $this->login();
        $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => 9])->assertCreated();
        $s = $this->getJson('/api/v1/me/tier-settings/character')->assertJsonPath('data.tiers.0.color', null)->json('data');
        $tiers = [['id' => $s['tiers'][0]['id'], 'name' => 'Amei', 'minimum_score' => 8, 'color' => 'pink'], ['name' => 'Resto', 'minimum_score' => 0]];
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'], 'tiers' => $tiers])->assertOk()
            ->assertJsonPath('data.tiers.0.color', 'pink')->assertJsonPath('data.tiers.1.color', null);
        $this->getJson('/api/v1/character/lists')->assertJsonPath('data.0.tier.color', 'pink');

        foreach (['gold', '#12345', '#12345g', 'url(#abc)'] as $invalid) {
            $tiers[1]['color'] = $invalid;
            $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'] + 1, 'tiers' => $tiers])->assertUnprocessable()
                ->assertJsonValidationErrors(['tiers.1.color' => 'Escolha uma cor da paleta ou uma cor no formato #rrggbb.']);
        }

        // Fúcsia (entre o roxo e o rosa) e uma cor própria.
        $tiers[0]['color'] = 'fuchsia';
        $tiers[1]['color'] = '#1A2b3C';
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'] + 1, 'tiers' => $tiers])->assertOk()
            ->assertJsonPath('data.tiers.0.color', 'fuchsia')->assertJsonPath('data.tiers.1.color', '#1A2b3C');
    }

    public function test_items_of_a_tier_follow_the_score_until_dragged_and_can_go_back(): void
    {
        $this->login();
        $add = fn (?float $score) => $this->postJson('/api/v1/character/lists', ['character_id' => Character::factory()->create()->id, 'score' => $score])->assertCreated()->json('data.id');
        // Todos no tier S (9 ou mais), inseridos fora da ordem de nota.
        $low = $add(9.1);
        $high = $add(9.8);
        $tieFirst = $add(9.5);
        $tieSecond = $add(9.5);
        $order = fn () => collect($this->getJson('/api/v1/character/lists?sort=tier&order=asc')->json('data'))->pluck('id')->all();

        // Padrão: maior nota primeiro; com a mesma nota, o que entrou antes.
        $this->assertSame([$high, $tieFirst, $tieSecond, $low], $order());
        $s = $this->getJson('/api/v1/me/tier-settings/character')->assertJsonPath('data.tiers.0.custom_order', false)->json('data');
        $top = $s['tiers'][0]['id'];

        // Arrastar o de menor nota para o começo liga a ordem própria do tier.
        $this->patchJson("/api/v1/me/tier-settings/character/items/{$low}/position", ['expected_revision' => $s['revision'], 'before_id' => $high])
            ->assertOk()->assertJsonPath('data.tiers.0.custom_order', true);
        $this->assertSame([$low, $high, $tieFirst, $tieSecond], $order());

        // Um item novo num tier com ordem própria entra no fim, mesmo com nota maior.
        $newest = $add(10);
        $this->assertSame([$low, $high, $tieFirst, $tieSecond, $newest], $order());

        // "Ordenar por nota" volta ao padrão.
        $revision = $this->getJson('/api/v1/me/tier-settings/character')->json('data.revision');
        $this->deleteJson("/api/v1/me/tier-settings/character/tiers/{$top}/custom-order")->assertOk()
            ->assertJsonPath('data.tiers.0.custom_order', false)->assertJsonPath('data.revision', $revision + 1);
        $this->assertSame([$newest, $high, $tieFirst, $tieSecond, $low], $order());

        // Só o dono mexe nos próprios tiers.
        $this->login();
        $this->deleteJson("/api/v1/me/tier-settings/character/tiers/{$top}/custom-order")->assertNotFound();
    }

    public function test_franchise_tiers_use_the_season_average_when_there_is_no_own_score(): void
    {
        $this->login();
        $byAverage = $this->postJson('/api/v1/anime/lists', ['franchise_id' => Anime::factory()->create()->franchise_id])->assertCreated();
        $this->patchJson('/api/v1/anime/lists/'.$byAverage->json('data.id').'/seasons/'.$byAverage->json('data.seasons.0.id'), ['score' => 9.9])->assertOk();
        $byScore = $this->postJson('/api/v1/anime/lists', ['franchise_id' => Anime::factory()->create()->franchise_id, 'score' => 9.2])->assertCreated()->json('data.id');

        $this->getJson('/api/v1/anime/lists?sort=tier&order=asc')->assertOk()
            ->assertJsonPath('data.0.id', $byAverage->json('data.id'))->assertJsonPath('data.1.id', $byScore);
    }

    public function test_scale_errors_are_in_portuguese(): void
    {
        $this->login();
        $s = $this->getJson('/api/v1/me/tier-settings/character')->json('data');
        $put = fn (array $tiers) => $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'], 'tiers' => $tiers])->assertUnprocessable();

        $put([['name' => 'S', 'minimum_score' => 5], ['name' => 's', 'minimum_score' => 0]])->assertJsonValidationErrors(['tiers.1.name' => 'Cada tier precisa de um nome diferente.']);
        $put([['name' => '', 'minimum_score' => 0]])->assertJsonPath('errors', ['tiers.0.name' => ['Dê um nome a cada tier.']]);
        $put([['name' => 'A', 'minimum_score' => 11]])->assertJsonPath('errors', ['tiers.0.minimum_score' => ['A nota mínima vai de 0 a 10.']]);
        $put([['name' => 'A', 'minimum_score' => 5.25], ['name' => 'B', 'minimum_score' => 0]])->assertJsonPath('errors', ['tiers.0.minimum_score' => ['Use no máximo uma casa decimal na nota mínima.']]);
        $put(array_map(fn ($i) => ['name' => "T{$i}", 'minimum_score' => 0], range(1, 31)))->assertJsonPath('errors.tiers', ['A escala pode ter no máximo 30 tiers.']);
        $put([['name' => 'A', 'minimum_score' => 0], ['name' => 'B', 'minimum_score' => 5]])->assertJsonPath('errors.tiers', ['As notas mínimas precisam ser diferentes, em ordem decrescente, e o último tier começa em 0.']);
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $s['revision'] + 1, 'tiers' => [['name' => 'A', 'minimum_score' => 0]]])->assertConflict()->assertJsonPath('message', 'A escala mudou em outra aba. Recarregue antes de salvar.');
    }

    public function test_templates_are_saved_replaced_by_name_and_deleted(): void
    {
        $this->login();
        $tiers = [['name' => 'Amei', 'minimum_score' => 7.5, 'color' => 'pink'], ['name' => 'Resto', 'minimum_score' => 0]];
        $id = $this->postJson('/api/v1/me/tier-templates', ['name' => 'Meu modelo', 'tiers' => $tiers])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/me/tier-templates')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tiers.0.name', 'Amei')->assertJsonPath('data.0.tiers.0.minimum_score', 7.5)
            ->assertJsonPath('data.0.tiers.0.color', 'pink')->assertJsonPath('data.0.tiers.1.color', null);

        $this->postJson('/api/v1/me/tier-templates', ['name' => 'MEU MODELO', 'tiers' => [['name' => 'Tudo', 'minimum_score' => 0]]])->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson('/api/v1/me/tier-templates')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'MEU MODELO')->assertJsonCount(1, 'data.0.tiers');

        $this->deleteJson("/api/v1/me/tier-templates/{$id}")->assertOk();
        $this->getJson('/api/v1/me/tier-templates')->assertJsonCount(0, 'data');
    }

    public function test_templates_belong_to_their_owner(): void
    {
        $this->login();
        $id = $this->postJson('/api/v1/me/tier-templates', ['name' => 'Meu', 'tiers' => [['name' => 'A', 'minimum_score' => 0]]])->json('data.id');
        $this->login();
        $this->getJson('/api/v1/me/tier-templates')->assertJsonCount(0, 'data');
        $this->deleteJson("/api/v1/me/tier-templates/{$id}")->assertNotFound();
        $this->assertDatabaseCount('tier_templates', 1);
    }

    public function test_template_errors_and_limit(): void
    {
        $user = $this->login();
        $valid = [['name' => 'A', 'minimum_score' => 0]];
        $post = fn (array $body) => $this->postJson('/api/v1/me/tier-templates', $body)->assertUnprocessable();
        $post(['name' => ' ', 'tiers' => $valid])->assertJsonPath('errors', ['name' => ['Dê um nome ao modelo.']]);
        $post(['name' => str_repeat('a', 51), 'tiers' => $valid])->assertJsonPath('errors', ['name' => ['O nome do modelo pode ter até 50 caracteres.']]);
        $post(['name' => 'X', 'tiers' => [['name' => 'A', 'minimum_score' => 0], ['name' => 'B', 'minimum_score' => 5]]])->assertJsonValidationErrors('tiers');
        $post(['name' => 'X', 'tiers' => []])->assertJsonPath('errors.tiers', ['A escala precisa de pelo menos um tier.']);
        foreach (range(1, TierTemplate::MAX_PER_USER) as $number) {
            TierTemplate::create(['user_id' => $user->id, 'name' => "Modelo {$number}", 'tiers' => $valid]);
        }
        $post(['name' => 'Mais um', 'tiers' => $valid])->assertJsonPath('errors', ['name' => ['Você já tem 20 modelos salvos. Apague um para salvar outro.']]);
        $this->postJson('/api/v1/me/tier-templates', ['name' => 'Modelo 1', 'tiers' => $valid])->assertOk();
    }

    public function test_the_tiers_of_a_visible_profile_can_be_read_for_copying(): void
    {
        $owner = $this->login();
        $revision = $this->getJson('/api/v1/me/tier-settings/character')->json('data.revision');
        $this->putJson('/api/v1/me/tier-settings/character', ['expected_revision' => $revision, 'tiers' => [['name' => 'Amei', 'minimum_score' => 7.5, 'color' => 'pink'], ['name' => 'Resto', 'minimum_score' => 0]]])->assertOk();

        $this->login();
        $this->getJson("/api/v1/users/{$owner->id}/tier-settings/character")->assertOk()->assertJsonPath('data', [
            ['name' => 'Amei', 'minimum_score' => 7.5, 'rank' => 0, 'color' => 'pink'],
            ['name' => 'Resto', 'minimum_score' => 0, 'rank' => 1, 'color' => null],
        ]);
        // Sem escala própria, vem a padrão, e a leitura não cria nada na conta da outra pessoa.
        $this->getJson("/api/v1/users/{$owner->id}/tier-settings/anime")->assertOk()->assertJsonCount(7, 'data')->assertJsonPath('data.0.name', 'S');
        $this->assertDatabaseMissing('tier_settings', ['user_id' => $owner->id, 'category' => 'anime']);
    }

    public function test_the_tiers_of_a_hidden_profile_cannot_be_read(): void
    {
        $private = User::factory()->create(['visibility' => 'private']);
        $suspended = User::factory()->create(['suspended_at' => now()]);
        $blocked = User::factory()->create();
        $viewer = $this->login();
        $url = fn (User $user) => "/api/v1/users/{$user->id}/tier-settings/franchise";
        $this->getJson($url($blocked))->assertOk();
        $this->postJson("/api/v1/users/{$blocked->id}/block")->assertSuccessful();
        foreach ([$private, $suspended, $blocked] as $hidden) {
            $this->getJson($url($hidden))->assertNotFound();
        }
        $this->getJson($url($viewer))->assertOk();
    }
}
