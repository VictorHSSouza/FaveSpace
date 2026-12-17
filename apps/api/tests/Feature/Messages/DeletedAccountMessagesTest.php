<?php

namespace Tests\Feature\Messages;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeletedAccountMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_the_other_person_keeps_the_conversation_with_a_deleted_account(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $bia->following()->attach($ana->id);
        $conversation = $this->actingAs($ana, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $bia->id])->json('data.id');
        $this->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => 'Oi, Bia!'])->assertCreated();
        $this->actingAs($bia, 'sanctum')->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => 'Oi!'])->assertCreated();

        // Durante o prazo: "Conta excluída", sem nome, e sem poder responder.
        $ana->requestDeletion();
        $this->assertDeletedForBia($bia, $conversation);

        // Voltar dentro do prazo traz o nome de volta.
        $ana->cancelDeletion();
        $this->assertSame($ana->name, $this->getJson("/api/v1/conversations/{$conversation}")->json('data.other.name'));

        // Apagada de vez: as mensagens da Ana ficam, sem remetente.
        $ana->requestDeletion();
        $this->travel(31)->days();
        $this->artisan('accounts:purge-deleted')->assertSuccessful();
        $this->assertDeletedForBia($bia, $conversation);
        $messages = $this->getJson("/api/v1/conversations/{$conversation}/messages")->json('data');
        $this->assertSame(['Oi, Bia!', 'Oi!'], array_column($messages, 'body'));
        $this->assertSame([null, $bia->id], array_column($messages, 'sender_id'));

        // Quando a Bia também sai, a conversa vai junto.
        $bia->requestDeletion();
        $this->travel(31)->days();
        $this->artisan('accounts:purge-deleted')->assertSuccessful();
        $this->assertSame(0, DB::table('conversations')->count());
        $this->assertSame(0, DB::table('messages')->count());
    }

    private function assertDeletedForBia(User $bia, int $conversation): void
    {
        $this->actingAs($bia, 'sanctum');
        $list = $this->getJson('/api/v1/conversations')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertSame(['id' => null, 'name' => 'Conta excluída', 'username' => null, 'avatar' => null, 'deleted' => true], $list[0]['other']);
        $this->assertFalse($list[0]['can_send']);
        $this->assertSame('Esta conta foi excluída.', $list[0]['send_blocker']);
        $this->getJson("/api/v1/conversations/{$conversation}/messages")->assertOk();
        $this->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => 'Ainda aí?'])->assertJsonValidationErrors('body');
    }

    private function user(): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'created_at' => now()->subWeek()]);
        $user->assignRole('user');

        return $user;
    }
}
