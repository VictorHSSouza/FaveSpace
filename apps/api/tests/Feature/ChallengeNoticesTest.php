<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Character;
use App\Models\User;
use App\Services\PushNotifier;
use App\Services\PushPreferences;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChallengeNoticesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.frontend_url' => 'https://favespace.test']);
        $this->travelTo('2026-12-17 09:00:00');
        $this->admin = $this->user('Admin', 'admin');
    }

    public function test_challenges_that_open_on_the_same_day_arrive_in_one_notice(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $this->actingAs($this->admin, 'sanctum');
        $this->postJson('/api/v1/moderation/challenges', ['title' => 'Melhor vilão', 'group_size' => 1])->assertCreated();
        $this->postJson('/api/v1/moderation/challenges', ['title' => 'Melhor casal', 'group_size' => 2, 'featured' => true])->assertCreated();
        $this->postJson('/api/v1/moderation/challenges', ['title' => 'Depois', 'group_size' => 1, 'starts_at' => now()->addDays(3)->toIso8601String()])->assertCreated();

        $this->artisan('challenges:notify')->assertSuccessful();
        $this->assertSame([], $this->notices($ana), 'Desafio novo só na rodada do dia');
        $this->artisan('challenges:notify --announce')->assertSuccessful();
        [$notice] = $this->notices($ana);
        $this->assertSame(['challenge_opened', 'opened', null], [$notice['kind'], $notice['action'], $notice['actor']]);
        $this->assertSame(['slug' => 'melhor-casal', 'title' => 'Melhor casal', 'more' => 1, 'winner' => [], 'rank' => null, 'reason' => null], $notice['challenge']);
        $this->assertCount(1, $this->notices($bia));
        $this->assertSame([], $this->notices($this->admin), 'Quem criou os desafios não é avisado');
        $this->assertSame(['Novos desafios: Melhor casal e mais 1', '/desafios'], $this->push($ana, $notice['id']));

        $this->artisan('challenges:notify --announce')->assertSuccessful();
        $this->assertCount(1, $this->notices($ana), 'Cada desafio é anunciado uma vez');

        $this->travel(3)->days();
        $this->artisan('challenges:notify --announce')->assertSuccessful();
        $this->assertSame(['Depois', 0], [$this->notices($ana)[0]['challenge']['title'], $this->notices($ana)[0]['challenge']['more']]);

        Challenge::where('slug', 'depois')->update(['status' => 'rejected']);
        $this->assertCount(1, $this->notices($ana), 'O aviso some quando o desafio sai do ar');
    }

    public function test_the_last_day_reminder_goes_to_people_who_vote_but_not_here_yet(): void
    {
        [$ana, $bia, $caio] = [$this->user('Ana'), $this->user('Bia'), $this->user('Caio')];
        $old = $this->challenge('Antigo', ['status' => 'closed', 'results_notified_at' => now()]);
        $ending = $this->challenge('Acabando', ['ends_at' => now()->addHours(20)]);
        $later = $this->challenge('Longe', ['ends_at' => now()->addDays(5)]);
        $character = Character::factory()->create();
        $this->entry($ana, $old, $character);
        $this->entry($bia, $old, $character);
        $this->entry($bia, $ending, $character);

        $this->artisan('challenges:notify')->assertSuccessful();
        [$notice] = $this->notices($ana);
        $this->assertSame(['challenge_ending', 'Acabando'], [$notice['kind'], $notice['challenge']['title']]);
        $this->assertSame([], $this->notices($bia), 'Já votou neste');
        $this->assertSame([], $this->notices($caio), 'Nunca votou em desafio');
        $this->assertSame(['Falta 1 dia para o desafio Acabando acabar', '/desafios/acabando'], $this->push($ana, $notice['id']));

        $this->artisan('challenges:notify')->assertSuccessful();
        $this->assertCount(1, $this->notices($ana));
        $this->assertNull($later->fresh()->reminded_at);
    }

    public function test_voters_hear_the_winner_and_where_their_first_pick_ended(): void
    {
        [$ana, $bia, $caio] = [$this->user('Ana'), $this->user('Bia'), $this->user('Caio')];
        $challenge = $this->challenge('Melhor mentor', ['ends_at' => now()->addHour(), 'reminded_at' => now()]);
        [$aizawa, $jiraiya] = [Character::factory()->create(['name' => 'Aizawa']), Character::factory()->create(['name' => 'Jiraiya'])];
        $this->vote($ana, $challenge, [[$jiraiya->id], [$aizawa->id]]);
        $this->vote($bia, $challenge, [[$aizawa->id], [$jiraiya->id]]);
        $this->vote($caio, $challenge, [[$jiraiya->id]]);

        $this->artisan('challenges:notify')->assertSuccessful();
        $this->assertSame([], $this->notices($ana), 'Ainda não acabou');

        $this->travel(2)->hours();
        $this->artisan('challenges:notify')->assertSuccessful();
        [$won] = $this->notices($ana);
        [$lost] = $this->notices($bia);
        $this->assertSame(['challenge_results', ['Jiraiya'], 1], [$won['kind'], $won['challenge']['winner'], $won['challenge']['rank']]);
        $this->assertSame(2, $lost['challenge']['rank']);
        $this->assertSame(['Resultado do desafio Melhor mentor: Jiraiya em 1º', '/desafios/melhor-mentor'], $this->push($bia, $lost['id']));

        $this->artisan('challenges:notify')->assertSuccessful();
        $this->assertCount(1, $this->notices($ana), 'O resultado sai uma vez');
        $challenge->delete();
        $this->assertSame([], $this->notices($ana));
    }

    public function test_suggesters_hear_whether_their_challenge_was_approved(): void
    {
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $this->actingAs($ana, 'sanctum');
        $yes = $this->postJson('/api/v1/challenge-suggestions', ['title' => 'Melhor rival', 'group_size' => 1])->assertCreated()->json('data.slug');
        $no = $this->postJson('/api/v1/challenge-suggestions', ['title' => 'Pior final', 'group_size' => 1])->assertCreated()->json('data.slug');

        $this->actingAs($this->admin, 'sanctum');
        $this->patchJson('/api/v1/moderation/challenges/'.Challenge::where('slug', $yes)->value('id'), ['status' => 'active'])->assertOk();
        $this->travel(1)->minutes();
        $this->patchJson('/api/v1/moderation/challenges/'.Challenge::where('slug', $no)->value('id'), ['status' => 'rejected', 'rejection_reason' => '  Já existe um desafio parecido.  '])->assertOk();
        $this->getJson('/api/v1/moderation/challenges?status=rejected')->assertJsonPath('data.0.rejection_reason', 'Já existe um desafio parecido.');
        $this->patchJson('/api/v1/moderation/challenges/'.Challenge::where('slug', $yes)->value('id'), ['featured' => true])->assertOk();

        $notices = $this->notices($ana);
        $this->assertSame([['challenge_suggestion', 'rejected', 'Pior final'], ['challenge_suggestion', 'approved', 'Melhor rival']],
            array_map(fn (array $item) => [$item['kind'], $item['action'], $item['challenge']['title']], $notices));
        $this->assertSame('Já existe um desafio parecido.', $notices[0]['challenge']['reason']);
        $this->assertNull($notices[1]['challenge']['reason']);
        $this->assertSame(['Sua sugestão de desafio Pior final não entrou desta vez. Motivo: Já existe um desafio parecido.', '/desafios/pior-final'], $this->push($ana, $notices[0]['id']));
        $this->assertSame([], $this->notices($bia));

        $this->artisan('challenges:notify --announce')->assertSuccessful();
        $this->assertCount(2, $this->notices($ana), 'Quem sugeriu já soube pela aprovação');
        $this->assertSame('Melhor rival', $this->notices($bia)[0]['challenge']['title']);

        $this->travel(1)->minutes();
        $this->actingAs($this->admin, 'sanctum')->patchJson('/api/v1/moderation/challenges/'.Challenge::where('slug', $no)->value('id'), ['status' => 'active'])->assertOk();
        $this->assertSame(['approved', 'Pior final'], [$this->notices($ana)[0]['action'], $this->notices($ana)[0]['challenge']['title']], 'Recusada e aprovada depois');
        $this->assertNull(Challenge::where('slug', $no)->value('rejection_reason'), 'Aprovar apaga o motivo');

        PushPreferences::update($ana, ['challenges' => false]);
        $this->assertNull(app(PushNotifier::class)->social($ana, $notices[0]['id'], false));
    }

    private function notices(User $user): array
    {
        return $this->actingAs($user, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->json('data');
    }

    /** @return array{0: string, 1: string} título e caminho no aparelho */
    private function push(User $user, string $id): array
    {
        $notification = app(PushNotifier::class)->social($user, $id, false)['payload']['notification'];

        return [$notification['title'], str_replace('https://favespace.test', '', $notification['navigate'])];
    }

    private function vote(User $user, Challenge $challenge, array $groups): void
    {
        $this->actingAs($user, 'sanctum')->putJson("/api/v1/challenges/{$challenge->slug}/entry", [
            'picks' => array_map(fn (array $ids) => ['character_ids' => $ids], $groups),
        ])->assertSuccessful();
    }

    /** Voto gravado direto, para desafios que já não aceitam votos. */
    private function entry(User $user, Challenge $challenge, Character $character): void
    {
        $entry = $challenge->entries()->create(['user_id' => $user->id]);
        $pick = $entry->picks()->create(['position' => 1, 'group_key' => (string) $character->id]);
        $pick->characters()->attach($character->id, ['slot' => 1]);
    }

    private function challenge(string $title, array $attributes = []): Challenge
    {
        $challenge = Challenge::create(['title' => $title, 'slug' => str($title)->slug()->value(), 'group_size' => 1, 'max_picks' => 5, 'status' => 'active']);
        $challenge->forceFill(['announced_at' => now(), ...$attributes])->save();

        return $challenge;
    }

    private function user(string $name, string $role = 'user'): User
    {
        return User::factory()->create(['name' => $name, 'email_verified_at' => now()])->assignRole($role);
    }
}
