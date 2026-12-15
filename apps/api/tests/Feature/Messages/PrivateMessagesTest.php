<?php

namespace Tests\Feature\Messages;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PrivateMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_two_people_talk_and_a_third_sees_nothing(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $bia->following()->attach($ana->id);
        $conversation = $this->start($ana, $bia);

        $this->send($ana, $conversation, 'Oi, Bia!')->assertCreated()->assertJsonPath('data.body', 'Oi, Bia!');
        $this->send($bia, $conversation, 'Oi!')->assertCreated();
        $this->send($ana, $conversation, 'Tudo bem?')->assertCreated();

        $this->actingAs($bia, 'sanctum');
        $list = $this->getJson('/api/v1/conversations')->assertOk()->json('data');
        $this->assertSame($ana->id, $list[0]['other']['id']);
        $this->assertSame('active', $list[0]['state']);
        $this->assertSame(1, $list[0]['unread_count']);
        $this->assertSame('Tudo bem?', $list[0]['last_message']['preview']);
        $this->assertSame(['Oi, Bia!', 'Oi!', 'Tudo bem?'], collect($this->getJson("/api/v1/conversations/{$conversation}/messages")->json('data'))->pluck('body')->all());
        $this->assertSame(['conversations' => 1, 'requests' => 0], $this->getJson('/api/v1/conversations/unread-count')->json('data'));

        $stranger = $this->user();
        $this->actingAs($stranger, 'sanctum');
        $this->getJson("/api/v1/conversations/{$conversation}")->assertNotFound();
        $this->getJson("/api/v1/conversations/{$conversation}/messages")->assertNotFound();
        $this->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => 'Entrei'])->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/conversations')->json('data'));
    }

    public function test_reading_shows_seen_to_the_other_person(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $bia->following()->attach($ana->id);
        $conversation = $this->start($ana, $bia);
        $first = $this->send($ana, $conversation, 'Primeira')->json('data.id');
        $this->send($ana, $conversation, 'Segunda');

        $this->actingAs($bia, 'sanctum')->patchJson("/api/v1/conversations/{$conversation}/read", ['message_id' => $first])->assertOk();
        $this->assertSame($first, $this->actingAs($ana, 'sanctum')->getJson("/api/v1/conversations/{$conversation}")->json('data.other_last_read_message_id'));
        $this->assertSame(1, $this->actingAs($bia, 'sanctum')->getJson("/api/v1/conversations/{$conversation}")->json('data.unread_count'));
        // Ler não volta para trás.
        $this->patchJson("/api/v1/conversations/{$conversation}/read")->assertOk();
        $this->patchJson("/api/v1/conversations/{$conversation}/read", ['message_id' => $first])->assertOk();
        $this->assertSame(0, $this->getJson("/api/v1/conversations/{$conversation}")->json('data.unread_count'));
    }

    public function test_people_you_do_not_follow_land_in_requests_with_one_message(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $conversation = $this->start($ana, $bia);
        $this->send($ana, $conversation, 'Oi, posso falar?')->assertCreated();
        $this->send($ana, $conversation, 'Oi??')->assertUnprocessable()->assertJsonValidationErrors('body');

        $this->actingAs($bia, 'sanctum');
        $this->assertSame([], $this->getJson('/api/v1/conversations')->json('data'));
        $this->assertSame('request', $this->getJson('/api/v1/conversations?folder=requests')->json('data.0.state'));
        $this->assertSame(['conversations' => 0, 'requests' => 1], $this->getJson('/api/v1/conversations/unread-count')->json('data'));

        $this->postJson("/api/v1/conversations/{$conversation}/accept")->assertOk()->assertJsonPath('data.state', 'active');
        $this->send($ana, $conversation, 'Obrigada!')->assertCreated();
    }

    public function test_replying_accepts_and_declining_hides_without_telling(): void
    {
        [$ana, $bia, $caio] = [$this->user(), $this->user(), $this->user()];
        $replied = $this->start($ana, $bia);
        $this->send($ana, $replied, 'Oi');
        $this->send($bia, $replied, 'Oi, tudo bem?')->assertCreated();
        $this->assertSame('active', $this->actingAs($bia, 'sanctum')->getJson("/api/v1/conversations/{$replied}")->json('data.state'));

        $declined = $this->start($caio, $bia);
        $this->send($caio, $declined, 'Oi');
        $this->actingAs($bia, 'sanctum')->postJson("/api/v1/conversations/{$declined}/decline")->assertOk();
        $this->assertSame([], $this->getJson('/api/v1/conversations?folder=requests')->json('data'));
        // Para quem escreveu, nada muda: a conversa continua lá, esperando.
        $this->assertSame('active', $this->actingAs($caio, 'sanctum')->getJson("/api/v1/conversations/{$declined}")->json('data.state'));
        $this->assertFalse($this->getJson("/api/v1/conversations/{$declined}")->json('data.can_send'));
    }

    public function test_message_privacy_limits_new_conversations(): void
    {
        [$ana, $bia, $caio] = [$this->user(), $this->user(), $this->user()];
        $bia->forceFill(['message_privacy' => 'nobody'])->save();
        $this->actingAs($ana, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $bia->id])->assertUnprocessable();

        $caio->forceFill(['message_privacy' => 'following'])->save();
        $this->postJson('/api/v1/conversations', ['user_id' => $caio->id])->assertUnprocessable();
        $caio->following()->attach($ana->id);
        $this->postJson('/api/v1/conversations', ['user_id' => $caio->id])->assertCreated();

        $this->actingAs($caio, 'sanctum')->patchJson('/api/v1/me/privacy', ['message_privacy' => 'nobody'])->assertOk()->assertJsonPath('data.message_privacy', 'nobody');
    }

    public function test_blocking_stops_messages_both_ways(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $bia->following()->attach($ana->id);
        $conversation = $this->start($ana, $bia);
        $this->send($ana, $conversation, 'Oi');
        $this->actingAs($bia, 'sanctum')->postJson("/api/v1/users/{$ana->id}/block")->assertOk();

        // Quem bloqueou ainda lê, mas não escreve; quem foi bloqueado não vê mais a conversa.
        $this->assertTrue($this->getJson("/api/v1/conversations/{$conversation}")->json('data.blocked'));
        $this->send($bia, $conversation, 'Tchau')->assertUnprocessable();
        $this->actingAs($ana, 'sanctum')->getJson("/api/v1/conversations/{$conversation}")->assertNotFound();
        $this->send($ana, $conversation, 'Oi?')->assertNotFound();
        $this->postJson('/api/v1/conversations', ['user_id' => $bia->id])->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/conversations')->json('data'));
    }

    public function test_suspended_accounts_and_unverified_email(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $bia->following()->attach($ana->id);
        $conversation = $this->start($ana, $bia);
        $this->send($ana, $conversation, 'Oi');
        $ana->forceFill(['suspended_at' => now()])->save();
        $this->actingAs($bia, 'sanctum')->getJson("/api/v1/conversations/{$conversation}")->assertNotFound();

        $unverified = $this->user();
        $unverified->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($unverified, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $bia->id])->assertForbidden();
    }

    public function test_new_accounts_only_reply_and_there_is_a_daily_limit(): void
    {
        $fresh = $this->user();
        $fresh->forceFill(['created_at' => now()->subHours(2)])->save();
        $this->actingAs($fresh, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $this->user()->id])->assertUnprocessable();

        $busy = $this->user();
        foreach (range(1, 10) as $index) {
            $this->actingAs($busy, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $this->user()->id])->assertCreated();
        }
        $this->postJson('/api/v1/conversations', ['user_id' => $this->user()->id])->assertUnprocessable()->assertJsonValidationErrors('user_id');
    }

    public function test_deleting_and_reporting_a_message(): void
    {
        [$ana, $bia, $mod] = [$this->user(), $this->user(), $this->user()];
        $mod->givePermissionTo('users.manage');
        $bia->following()->attach($ana->id);
        $conversation = $this->start($ana, $bia);
        foreach (range(1, 12) as $index) {
            $this->send($ana, $conversation, "Mensagem {$index}");
        }
        $last = $this->send($ana, $conversation, 'Algo ofensivo')->json('data.id');
        $deleted = $this->send($ana, $conversation, 'Ops')->json('data.id');

        $this->actingAs($bia, 'sanctum')->deleteJson("/api/v1/messages/{$deleted}")->assertForbidden();
        $this->actingAs($ana, 'sanctum')->deleteJson("/api/v1/messages/{$deleted}")->assertOk()->assertJsonPath('data.status', 'deleted')->assertJsonPath('data.body', null);
        $this->postJson("/api/v1/messages/{$last}/reports", ['reason' => 'Eu mesma'])->assertUnprocessable();

        $this->actingAs($bia, 'sanctum')->postJson("/api/v1/messages/{$last}/reports", ['reason' => 'Ofensa'])->assertCreated();
        $report = $this->actingAs($mod, 'sanctum')->getJson('/api/v1/moderation/message-reports')->assertOk()->json('data.0');
        $this->assertCount(11, $report['context']);
        $this->assertSame('Mensagem 3', $report['context'][0]['body']);
        $this->assertTrue($report['context'][10]['reported']);
        $this->actingAs($bia, 'sanctum')->getJson('/api/v1/moderation/message-reports')->assertForbidden();
        // A moderação não lê a conversa.
        $this->actingAs($mod, 'sanctum')->getJson("/api/v1/conversations/{$conversation}/messages")->assertNotFound();

        $this->patchJson("/api/v1/moderation/message-reports/{$report['id']}", ['status' => 'resolved', 'action' => 'hide', 'reason' => 'Ofensa confirmada'])->assertOk();
        $messages = collect($this->actingAs($bia, 'sanctum')->getJson("/api/v1/conversations/{$conversation}/messages")->json('data'))->keyBy('id');
        $this->assertSame('hidden', $messages[$last]['status']);
        $this->assertNull($messages[$last]['body']);
        $this->assertSame('deleted', $messages[$deleted]['status']);
    }

    public function test_older_messages_page_without_repeating(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $bia->following()->attach($ana->id);
        $conversation = $this->start($ana, $bia);
        foreach (range(1, 35) as $index) {
            DB::table('messages')->insert(['conversation_id' => $conversation, 'sender_id' => $ana->id, 'body' => "M{$index}", 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->actingAs($bia, 'sanctum');
        $latest = $this->getJson("/api/v1/conversations/{$conversation}/messages")->json();
        $this->assertCount(30, $latest['data']);
        $this->assertTrue($latest['meta']['has_more']);
        $this->assertSame('M35', end($latest['data'])['body']);
        $older = $this->getJson("/api/v1/conversations/{$conversation}/messages?before={$latest['data'][0]['id']}")->json();
        $this->assertSame(['M1', 'M2', 'M3', 'M4', 'M5'], collect($older['data'])->pluck('body')->all());
        $this->assertFalse($older['meta']['has_more']);
        $this->assertSame([], $this->getJson("/api/v1/conversations/{$conversation}/messages?after=".end($latest['data'])['id'])->json('data'));
    }

    private function start(User $from, User $to): int
    {
        return $this->actingAs($from, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $to->id])->assertSuccessful()->json('data.id');
    }

    private function send(User $from, int $conversation, string $body)
    {
        return $this->actingAs($from, 'sanctum')->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => $body]);
    }

    private function user(): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'created_at' => now()->subWeek()]);
        $user->assignRole('user');

        return $user;
    }
}
