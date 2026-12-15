<?php

namespace Tests\Feature\Messages;

use App\Events\ConversationChanged;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RealtimeMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['broadcasting.default' => 'reverb']);
    }

    public function test_each_person_only_joins_their_own_channel(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $join = fn (string $channel, string $socket = '123.456') => $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => $socket, 'channel_name' => $channel]);

        $join("private-user.{$ana->id}")->assertUnauthorized();
        $this->actingAs($ana, 'sanctum');
        $signature = hash_hmac('sha256', "123.456:private-user.{$ana->id}", config('broadcasting.connections.reverb.secret'));
        $join("private-user.{$ana->id}")->assertOk()->assertJsonPath('auth', 'favespace:'.$signature);
        $join("private-user.{$bia->id}")->assertForbidden();
        $join("private-user.0{$ana->id}")->assertForbidden();
        $join('private-conversation.1')->assertForbidden();
        $join("private-user.{$ana->id}", 'x:y')->assertUnprocessable();

        $ana->forceFill(['suspended_at' => now()])->save();
        $join("private-user.{$ana->id}")->assertForbidden();
    }

    public function test_session_tells_whether_realtime_is_on(): void
    {
        $this->actingAs($this->user(), 'sanctum');
        $this->getJson('/api/v1/user')->assertOk()->assertJsonPath('realtime_key', 'favespace');
        config(['broadcasting.default' => 'null']);
        $this->assertNull($this->getJson('/api/v1/user')->json('realtime_key'));
        $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => 'private-user.1'])->assertNotFound();
    }

    public function test_changes_reach_both_people_without_the_text(): void
    {
        Event::fake([ConversationChanged::class]);
        [$ana, $bia] = [$this->user(), $this->user()];
        $conversation = $this->actingAs($ana, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $bia->id])->json('data.id');
        $message = $this->withHeader('X-Socket-ID', '9.9')->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => 'Segredo'])->json('data.id');
        $this->actingAs($bia, 'sanctum')->postJson("/api/v1/conversations/{$conversation}/accept")->assertOk();
        $this->patchJson("/api/v1/conversations/{$conversation}/read")->assertOk();
        // Reler não avisa de novo.
        $this->patchJson("/api/v1/conversations/{$conversation}/read")->assertOk();
        $this->actingAs($ana, 'sanctum')->deleteJson("/api/v1/messages/{$message}")->assertOk();

        $events = Event::dispatched(ConversationChanged::class)->map(fn ($call) => $call[0])->values();
        $this->assertSame(['sent', 'accepted', 'read', 'deleted'], $events->pluck('kind')->all());
        $this->assertSame([$ana->id, $bia->id, $bia->id, $ana->id], $events->pluck('actorId')->all());
        $this->assertSame(["private-user.{$ana->id}", "private-user.{$bia->id}"], array_map('strval', $events[0]->broadcastOn()));
        $this->assertSame(['conversation_id' => $conversation, 'kind' => 'sent', 'actor_id' => $ana->id, 'message_id' => $message], $events[0]->broadcastWith());
        // A aba que enviou não recebe o próprio aviso.
        $this->assertSame('9.9', $events[0]->socket);
    }

    public function test_declining_is_silent_and_blocked_people_are_left_out(): void
    {
        Event::fake([ConversationChanged::class]);
        [$ana, $bia] = [$this->user(), $this->user()];
        $conversation = $this->actingAs($ana, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $bia->id])->json('data.id');
        $message = $this->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => 'Oi'])->json('data.id');
        $this->actingAs($bia, 'sanctum')->postJson("/api/v1/conversations/{$conversation}/decline")->assertOk();
        Event::assertDispatchedTimes(ConversationChanged::class, 1);

        $this->postJson("/api/v1/users/{$ana->id}/block")->assertOk();
        $this->patchJson("/api/v1/conversations/{$conversation}/read", ['message_id' => $message])->assertOk();
        $this->assertSame([$bia->id], Event::dispatched(ConversationChanged::class)->last()[0]->recipients);
    }

    public function test_message_is_saved_when_the_realtime_server_is_down(): void
    {
        // Porta sem ninguém escutando.
        config(['broadcasting.connections.reverb.options.port' => 1]);
        [$ana, $bia] = [$this->user(), $this->user()];
        $conversation = $this->actingAs($ana, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $bia->id])->json('data.id');
        $this->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => 'Chegou'])->assertCreated();
        $this->assertDatabaseHas('messages', ['conversation_id' => $conversation, 'body' => 'Chegou']);
    }

    private function user(): User
    {
        $user = User::factory()->create(['created_at' => now()->subWeek()]);
        $user->assignRole('user');

        return $user;
    }
}
