<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterQuote;
use App\Models\User;
use App\Services\PushNotifier;
use App\Services\PushPreferences;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuoteNoticesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.frontend_url' => 'https://favespace.test']);
        $this->admin = $this->user('Admin', 'admin');
    }

    public function test_quem_sugeriu_sabe_se_a_citacao_foi_aprovada_ou_recusada(): void
    {
        $character = Character::factory()->create(['name' => 'Naruto Uzumaki']);
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $yes = $this->suggest($ana, $character, 'Eu nunca volto atrás na minha palavra.');
        $no = $this->suggest($ana, $character, 'Uma frase que não existe.');

        $this->review($yes, ['status' => 'approved']);
        $this->travel(1)->minutes();
        $this->review($no, ['status' => 'rejected']);
        // Editar sem mudar o status, ou repetir o mesmo status, não avisa de novo.
        $this->review($yes, ['text' => 'Eu nunca volto atrás na minha palavra!']);
        $this->review($yes, ['status' => 'approved']);

        $notices = $this->notices($ana);
        $this->assertSame([['quote_suggestion', 'rejected', 'Naruto Uzumaki'], ['quote_suggestion', 'approved', 'Naruto Uzumaki']],
            array_map(fn (array $item) => [$item['kind'], $item['action'], $item['quote']['character_name']], $notices));
        $this->assertNull($notices[0]['actor']);
        $this->assertSame($character->id, $notices[1]['quote']['character_id']);
        $this->assertSame(
            ['Sua citação de Naruto Uzumaki foi aprovada. Obrigado por ajudar o FaveSpace!', "/personagens/{$character->id}"],
            $this->push($ana, $notices[1]['id']),
        );
        $this->assertSame(
            ['Sua sugestão de citação de Naruto Uzumaki não entrou desta vez. Obrigado por contribuir!', '/notificacoes'],
            $this->push($ana, $notices[0]['id']),
        );
        $this->assertSame([], $this->notices($bia));

        // Recusada e aprovada depois: avisa de novo.
        $this->travel(1)->minutes();
        $this->review($no, ['status' => 'approved']);
        $this->assertSame(['approved', 3], [$this->notices($ana)[0]['action'], count($this->notices($ana))]);

        PushPreferences::update($ana, ['quotes' => false]);
        $this->assertNull(app(PushNotifier::class)->social($ana, $this->notices($ana)[0]['id'], false));
    }

    public function test_sem_aviso_para_citacao_da_moderacao_nem_para_conta_suspensa(): void
    {
        $character = Character::factory()->create();
        $own = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/moderation/character-quotes', [
            'character_id' => $character->id, 'text' => 'Cadastrada pela moderação.',
        ])->assertCreated()->json('data.id');
        $this->review($own, ['status' => 'rejected']);
        $this->review($own, ['status' => 'approved']);
        $this->assertSame([], $this->notices($this->admin));

        $ana = $this->user('Ana');
        $quote = $this->suggest($ana, $character, 'Uma frase marcante.');
        $ana->forceFill(['suspended_at' => now()])->save();
        $this->review($quote, ['status' => 'approved']);
        $this->assertSame(0, $ana->notifications()->count());
    }

    public function test_o_aviso_some_com_a_citacao_ou_quando_o_personagem_sai_do_catalogo(): void
    {
        $ana = $this->user('Ana');
        $gone = Character::factory()->create();
        $hidden = Character::factory()->create();
        $first = $this->suggest($ana, $gone, 'Primeira frase.');
        $second = $this->suggest($ana, $hidden, 'Segunda frase.');
        $this->review($first, ['status' => 'approved']);
        $this->review($second, ['status' => 'approved']);
        $this->assertCount(2, $this->notices($ana));

        CharacterQuote::whereKey($first)->delete();
        $hidden->forceFill(['source' => 'outro-catalogo'])->save();

        $this->assertSame([], $this->notices($ana));
    }

    private function suggest(User $user, Character $character, string $text): int
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/character/quotes', [
            'character_id' => $character->id, 'text' => $text,
        ])->assertCreated()->json('data.id');
    }

    private function review(int $quote, array $changes): void
    {
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/v1/moderation/character-quotes/{$quote}", $changes)->assertOk();
    }

    /** Só os avisos de citação: a primeira aprovada também rende uma conquista. */
    private function notices(User $user): array
    {
        $items = $this->actingAs($user, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->json('data');

        return array_values(array_filter($items, fn (array $item) => $item['kind'] === 'quote_suggestion'));
    }

    /** @return array{0: string, 1: string} título e caminho no aparelho */
    private function push(User $user, string $id): array
    {
        $notification = app(PushNotifier::class)->social($user, $id, false)['payload']['notification'];

        return [$notification['title'], str_replace('https://favespace.test', '', $notification['navigate'])];
    }

    private function user(string $name, string $role = 'user'): User
    {
        return User::factory()->create(['name' => $name, 'email_verified_at' => now()])->assignRole($role);
    }
}
