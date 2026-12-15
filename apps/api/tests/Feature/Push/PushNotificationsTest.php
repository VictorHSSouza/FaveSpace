<?php

namespace Tests\Feature\Push;

use App\Jobs\SendPush;
use App\Models\AnimeList;
use App\Models\FranchiseList;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserBlock;
use App\Notifications\FollowRequested;
use App\Notifications\ReviewActivity;
use App\Notifications\SeasonPremiering;
use App\Services\PushNotifier;
use App\Services\PushPreferences;
use App\Services\PushSender;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private object $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['push.public_key' => 'publica', 'push.private_key' => 'privada', 'services.frontend_url' => 'https://favespace.test']);
        Queue::fake([SendPush::class]);
        $this->sender = new class extends PushSender
        {
            public array $sent = [];

            public array $answers = [];

            public function send(PushSubscription $device, array $payload, array $options = []): array
            {
                $this->sent[] = [...$payload['notification'], 'device' => $device->id, 'urgency' => $options['urgency'] ?? null];

                return ['status' => array_shift($this->answers) ?? self::SENT, 'retry_after' => 0];
            }
        };
    }

    public function test_message_tells_who_wrote_and_never_the_text(): void
    {
        [$ana, $bia, $conversation] = $this->pair();
        $this->message($ana, $conversation, 'Segredo');
        $job = $this->jobs()[0];
        $this->assertSame([$bia->id, 'push', PushNotifier::DELAY_SECONDS], [$job->userId, $job->queue, $job->delay]);
        $this->assertStringNotContainsString('Segredo', serialize($job));

        $this->handle($job);
        $this->assertSame([[
            'title' => 'Ana Maria enviou uma mensagem', 'lang' => 'pt-BR', 'tag' => "conversa-{$conversation}",
            'navigate' => "https://favespace.test/mensagens/{$conversation}", 'app_badge' => '1',
            'device' => $bia->pushSubscriptions()->value('id'), 'urgency' => 'high',
        ]], $this->sender->sent);

        PushPreferences::update($bia, ['hide_names' => true]);
        $this->travel(6)->minutes();
        $this->message($ana, $conversation);
        $this->handle($this->jobs()[1]);
        $this->assertSame('Você tem uma mensagem nova', $this->sender->sent[1]['title']);
    }

    public function test_nothing_is_queued_without_a_device_or_keys(): void
    {
        [$ana, $bia, $conversation] = $this->pair();
        config(['push.private_key' => null]);
        $this->message($ana, $conversation);
        config(['push.private_key' => 'privada']);
        $bia->pushSubscriptions()->delete();
        $this->message($ana, $conversation);
        Queue::assertNothingPushed();
    }

    public function test_message_is_not_pushed_when_it_should_no_longer_appear(): void
    {
        $cases = [
            'lida' => fn ($ana, $bia, $conversation) => $this->actingAs($bia, 'sanctum')->patchJson("/api/v1/conversations/{$conversation}/read")->assertOk(),
            'apagada' => fn ($ana, $bia, $conversation, $message) => $this->actingAs($ana, 'sanctum')->deleteJson("/api/v1/messages/{$message}")->assertOk(),
            'bloqueio de quem recebe' => fn ($ana, $bia) => UserBlock::create(['blocker_id' => $bia->id, 'blocked_id' => $ana->id]),
            'bloqueio de quem envia' => fn ($ana, $bia) => UserBlock::create(['blocker_id' => $ana->id, 'blocked_id' => $bia->id]),
            'quem envia suspenso' => fn ($ana) => $ana->forceFill(['suspended_at' => now()])->save(),
            'quem recebe suspenso' => fn ($ana, $bia) => $bia->forceFill(['suspended_at' => now()])->save(),
            'mensagens desligadas' => fn ($ana, $bia) => PushPreferences::update($bia, ['messages' => false]),
        ];
        foreach ($cases as $name => $change) {
            [$ana, $bia, $conversation] = $this->pair();
            $message = $this->message($ana, $conversation);
            $change($ana, $bia, $conversation, $message);
            $this->handle(last($this->jobs()));
            $this->assertSame([], $this->sender->sent, $name);
        }
    }

    public function test_message_request_hides_who_wrote(): void
    {
        [$ana, $bia] = [$this->user('Nome Abusivo'), $this->user('Bia')];
        $this->device($bia);
        $conversation = $this->actingAs($ana, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $bia->id])->json('data.id');
        $this->message($ana, $conversation);
        $this->handle($this->jobs()[0]);
        $this->assertSame('Você tem uma solicitação de mensagem', $this->sender->sent[0]['title']);

        // Recusada, não avisa mais.
        $this->travel(6)->minutes();
        $this->actingAs($bia, 'sanctum')->postJson("/api/v1/conversations/{$conversation}/decline")->assertOk();
        $this->handle($this->jobs()[0]);
        $this->assertCount(1, $this->sender->sent);
    }

    public function test_conversation_pushes_once_per_interval_and_does_not_lose_the_last_message(): void
    {
        config(['queue.default' => 'database']);
        [$ana, , $conversation] = $this->pair();
        $this->message($ana, $conversation);
        $this->message($ana, $conversation);
        $this->travel(10)->seconds();
        [$first, $second] = $this->jobs();
        $this->handle($first);
        // A segunda já existia quando o aviso saiu: ele valeu pelas duas.
        $this->handle($second);
        $this->assertCount(1, $this->sender->sent);
        $this->assertCount(2, $this->jobs());

        $this->travel(60)->seconds();
        $this->message($ana, $conversation);
        $this->travel(5)->seconds();
        $this->message($ana, $conversation);
        $this->travel(10)->seconds();
        [, , $third, $fourth] = $this->jobs();
        $this->handle($third);
        $this->handle($fourth);
        $this->assertCount(1, $this->sender->sent);
        // Só a mais nova espera o intervalo acabar.
        $this->assertCount(5, $this->jobs());
        $waiting = $this->jobs()[4];
        $this->assertSame($fourth->reference, $waiting->reference);
        $this->assertEqualsWithDelta(226, $waiting->delay, 2);

        $this->travel($waiting->delay)->seconds();
        $this->handle($waiting);
        $this->assertCount(2, $this->sender->sent);
    }

    public function test_busy_service_is_retried_only_for_the_missing_devices(): void
    {
        config(['queue.default' => 'database']);
        [$ana, $bia, $conversation] = $this->pair();
        $second = $this->device($bia, 'b');
        $this->message($ana, $conversation);
        $this->sender->answers = [PushSender::SENT, PushSender::RETRY, PushSender::RETRY];
        $this->handle($this->jobs()[0]);
        $retry = $this->jobs()[1];
        $this->assertSame([[$second->id], 1, 60], [$retry->deviceIds, $retry->round, $retry->delay]);

        $this->handle($retry);
        $this->assertSame([[$second->id], 2, 300], [$this->jobs()[2]->deviceIds, $this->jobs()[2]->round, $this->jobs()[2]->delay]);
        $this->handle($this->jobs()[2]);
        $this->assertCount(4, $this->sender->sent);
        $this->assertCount(3, $this->jobs());
    }

    public function test_failure_in_the_queue_does_not_fail_the_message(): void
    {
        [$ana, , $conversation] = $this->pair();
        $this->mock(PushNotifier::class)->shouldReceive('messageSent')->once()->andThrow(new \RuntimeException('fila fora do ar'));
        $this->message($ana, $conversation);
        $this->assertDatabaseHas('messages', ['conversation_id' => $conversation]);
    }

    public function test_follow_request_pushes_once_and_respects_preference_and_reading(): void
    {
        $ana = $this->user('Ana Maria');
        $bia = $this->user('Bia');
        $bia->forceFill(['visibility' => 'private'])->save();
        $this->device($bia);
        $request = $this->actingAs($ana, 'sanctum')->postJson("/api/v1/users/{$bia->id}/follow")->assertStatus(202)->json('data.follow_request_id');
        $this->assertCount(1, $this->jobs());
        $this->handle($this->jobs()[0]);
        $this->assertSame(['Ana Maria pediu para seguir você', "https://favespace.test/perfil/{$ana->id}"], [$this->sender->sent[0]['title'], $this->sender->sent[0]['navigate']]);

        // Pedir de novo na mesma hora não toca outra vez.
        $bia->notify(new FollowRequested($request, $ana->id));
        $this->handle($this->jobs()[1]);
        $this->assertCount(1, $this->sender->sent);

        $this->travel(2)->hours();
        $bia->notify(new FollowRequested($request, $ana->id));
        PushPreferences::update($bia, ['follows' => false]);
        $this->handle($this->jobs()[2]);
        PushPreferences::update($bia, ['follows' => true]);
        $bia->unreadNotifications()->update(['read_at' => now()]);
        $this->handle($this->jobs()[2]);
        $this->assertCount(1, $this->sender->sent);
    }

    public function test_comments_reactions_and_premieres_open_the_right_page(): void
    {
        [$ana, $bia] = [$this->user('Ana Maria'), $this->user('Bia')];
        $this->device($bia);
        $list = FranchiseList::factory()->public()->create(['user_id' => $bia->id]);
        $review = $list->reviews()->create(['review' => 'Pública', 'is_public' => true]);
        $comment = $review->comments()->create(['user_id' => $ana->id, 'body' => 'Fim da história']);
        // A fábrica usa um anime da própria franquia da lista.
        $anime = AnimeList::factory()->create(['franchise_list_id' => $list->id])->anime;
        $anime->forceFill(['title' => 'Frieren', 'title_english' => null])->save();

        $bia->notify(new ReviewActivity('franchise', $review->id, $ana->id, 'like'));
        $this->handle($this->jobs()[0]);
        $this->assertSame([], $this->sender->sent, 'Curtidas vêm desligadas');

        PushPreferences::update($bia, ['reactions' => true]);
        $bia->notify(new ReviewActivity('franchise', $review->id, $ana->id, 'comment', $comment->id));
        $bia->notify(new ReviewActivity('franchise', $review->id, $ana->id, 'mention', $comment->id));
        $bia->notify(new SeasonPremiering($anime->id, $list->id, '2027-01-08'));
        foreach ($this->jobs() as $job) {
            $this->handle($job);
        }
        $site = 'https://favespace.test';
        $this->assertSame([
            ['Ana Maria curtiu sua resenha', "{$site}/resenha/anime/{$review->id}"],
            ['Ana Maria comentou em sua resenha', "{$site}/resenha/anime/{$review->id}"],
            ['Ana Maria marcou você em um comentário', "{$site}/resenha/anime/{$review->id}"],
            ['Frieren estreia em 08/01/2027', "{$site}/biblioteca/{$list->id}"],
        ], array_map(fn (array $sent) => [$sent['title'], $sent['navigate']], $this->sender->sent));
        $this->assertStringNotContainsString('Fim da história', json_encode($this->sender->sent, JSON_UNESCAPED_UNICODE));

        PushPreferences::update($bia, ['hide_names' => true]);
        $this->handle($this->jobs()[1]);
        $this->assertSame('Você tem um comentário novo', last($this->sender->sent)['title']);

        // Resenha que deixou de ser visível ou comentário apagado não avisam.
        $comment->delete();
        $this->handle($this->jobs()[1]);
        $this->assertCount(5, $this->sender->sent);
    }

    public function test_migration_goes_back_and_forth(): void
    {
        $migration = require database_path('migrations/2026_12_18_100000_add_push_notifications.php');
        $user = $this->user('Ana');
        $migration->down();
        $this->assertFalse(Schema::hasTable('push_subscriptions') || Schema::hasColumn('users', 'push_preferences') || Schema::hasColumn('conversation_participants', 'last_pushed_at'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('push_subscriptions'));
        $this->assertSame(PushPreferences::DEFAULTS, PushPreferences::for($user->fresh()));
    }

    /** @return array{User, User, int} Ana escreve, Bia recebe num aparelho. */
    private function pair(): array
    {
        [$ana, $bia] = [$this->user('Ana Maria'), $this->user('Bia')];
        $bia->following()->attach($ana->id);
        $this->device($bia);
        $conversation = $this->actingAs($ana, 'sanctum')->postJson('/api/v1/conversations', ['user_id' => $bia->id])->json('data.id');

        return [$ana, $bia, $conversation];
    }

    private function message(User $sender, int $conversation, string $body = 'Oi'): int
    {
        return $this->actingAs($sender, 'sanctum')->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => $body])->assertCreated()->json('data.id');
    }

    /** @return list<SendPush> */
    private function jobs(): array
    {
        return Queue::pushed(SendPush::class)->values()->all();
    }

    private function handle(SendPush $job): void
    {
        $job->handle(app(PushNotifier::class), $this->sender);
    }

    private function device(User $user, string $key = 'a'): PushSubscription
    {
        $endpoint = "https://fcm.googleapis.com/fcm/send/{$user->id}-{$key}";

        return PushSubscription::create(['user_id' => $user->id, 'endpoint' => $endpoint, 'endpoint_hash' => PushSubscription::hash($endpoint), 'public_key' => 'p', 'auth_token' => 'a']);
    }

    private function user(string $name = 'Pessoa'): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now(), 'created_at' => now()->subWeek()]);
        $user->assignRole('user');

        return $user;
    }
}
