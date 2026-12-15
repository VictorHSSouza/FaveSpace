<?php

namespace Tests\Feature\Push;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\PushSender;
use Database\Seeders\RolesAndPermissionsSeeder;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\VAPID;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PushDevicesTest extends TestCase
{
    use RefreshDatabase;

    // Chaves de exemplo da RFC 8291.
    private const KEYS = ['p256dh' => 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', 'auth' => 'BTBZMqHH6r4Tts7J_aSIgg'];

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/segredo-do-aparelho';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['push.public_key' => 'publica', 'push.private_key' => 'privada']);
    }

    public function test_person_turns_on_lists_and_removes_devices_without_leaking_the_endpoint(): void
    {
        $ana = $this->user();
        $this->getJson('/api/v1/me/push')->assertUnauthorized();
        $this->actingAs($ana, 'sanctum');
        $created = $this->register()->assertCreated()->assertJsonPath('data.name', 'Chrome no Android')
            ->assertJsonPath('data.fingerprint', hash('sha256', self::ENDPOINT));
        $this->register()->assertOk()->assertJsonPath('data.id', $created->json('data.id'));

        $shown = $this->getJson('/api/v1/me/push')->assertOk()->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.public_key', 'publica')->assertJsonCount(1, 'data.devices');
        $this->assertStringNotContainsString('segredo-do-aparelho', $shown->content());
        $this->assertStringNotContainsString('privada', $shown->content());
        $this->assertStringNotContainsString(self::KEYS['auth'], $shown->content());

        $this->actingAs($this->user(), 'sanctum')->deleteJson('/api/v1/me/push/devices/'.$created->json('data.id'))->assertNotFound();
        $this->actingAs($ana, 'sanctum')->deleteJson('/api/v1/me/push/devices/'.$created->json('data.id'))->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_device_belongs_to_the_last_person_who_turned_it_on(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        $this->actingAs($ana, 'sanctum');
        $this->register()->assertCreated();
        $this->actingAs($bia, 'sanctum');
        $this->register()->assertOk();

        $this->assertSame(0, $ana->pushSubscriptions()->count());
        $this->assertSame(1, $bia->pushSubscriptions()->count());
    }

    public function test_device_limit_does_not_block_renewing_one_that_already_exists(): void
    {
        $this->actingAs($this->user(), 'sanctum');
        foreach (range(1, 10) as $number) {
            $this->register(self::ENDPOINT.$number)->assertCreated();
        }
        $this->register(self::ENDPOINT.'11')->assertUnprocessable();
        $this->register(self::ENDPOINT.'10')->assertOk();
    }

    #[DataProvider('endpoints')]
    public function test_only_known_services_are_accepted(string $endpoint, bool $accepted): void
    {
        $this->assertSame($accepted, PushSender::allowsEndpoint($endpoint));
    }

    public static function endpoints(): array
    {
        return [
            'Google' => ['https://fcm.googleapis.com/fcm/send/abc:DEF-_1', true],
            'Mozilla' => ['https://updates.push.services.mozilla.com/wpush/v2/abc', true],
            'Apple' => ['https://web.push.apple.com/abc', true],
            'Microsoft' => ['https://wns2-bl2p.notify.windows.com/w/?token=a%2fb', true],
            'porta padrão' => ['https://fcm.googleapis.com:443/x', true],
            'HTTP' => ['http://fcm.googleapis.com/x', false],
            'outra porta' => ['https://fcm.googleapis.com:8443/x', false],
            'rede interna' => ['https://127.0.0.1/x', false],
            'metadados da nuvem' => ['https://169.254.169.254/latest', false],
            'sufixo parecido' => ['https://fcm.googleapis.com.evil.test/x', false],
            'prefixo parecido' => ['https://evilpush.apple.com/x', false],
            'usuário no endereço' => ['https://fcm.googleapis.com@evil.test/x', false],
            'barra invertida' => ['https://evil.test\\.push.apple.com/x', false],
            'quebra de linha' => ["https://fcm.googleapis.com/x\nHost: evil", false],
            'sem caminho' => ['https://fcm.googleapis.com', false],
        ];
    }

    public function test_bad_devices_are_refused(): void
    {
        $this->actingAs($this->user(), 'sanctum');
        $this->register('https://10.0.0.5/x')->assertUnprocessable()->assertJsonValidationErrors('endpoint');
        $this->postJson('/api/v1/me/push/devices', ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'curta', 'auth' => self::KEYS['auth']]])
            ->assertUnprocessable()->assertJsonValidationErrors('keys.p256dh');
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_without_keys_the_feature_is_off(): void
    {
        config(['push.private_key' => null]);
        $this->actingAs($this->user(), 'sanctum');
        $this->getJson('/api/v1/me/push')->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.public_key', null);
        $this->register()->assertNotFound();
    }

    public function test_preferences_keep_what_was_not_sent(): void
    {
        $this->actingAs($this->user(), 'sanctum');
        $this->getJson('/api/v1/me/push')->assertJsonPath('data.preferences.messages', true)->assertJsonPath('data.preferences.reactions', false);
        $this->patchJson('/api/v1/me/push/preferences', ['messages' => false, 'estranho' => true])->assertOk()->assertJsonMissingPath('data.estranho');
        $this->patchJson('/api/v1/me/push/preferences', ['reactions' => true])->assertOk()
            ->assertJsonPath('data.messages', false)->assertJsonPath('data.reactions', true)->assertJsonPath('data.comments', true);
        $this->patchJson('/api/v1/me/push/preferences', ['messages' => 'talvez'])->assertUnprocessable();
        $this->assertArrayNotHasKey('push_preferences', $this->getJson('/api/v1/user')->json());
    }

    public function test_signing_out_stops_the_device_and_revoking_access_stops_all(): void
    {
        $ana = $this->user();
        $this->actingAs($ana, 'sanctum');
        $this->register()->assertCreated();
        $this->register(self::ENDPOINT.'2')->assertCreated();

        $this->postJson('/api/v1/logout', ['push_endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame([self::ENDPOINT.'2'], $ana->pushSubscriptions()->pluck('endpoint')->all());

        $ana->revokeAllAccess();
        $this->assertSame(0, $ana->pushSubscriptions()->count());
    }

    public function test_sender_encrypts_and_handles_each_answer(): void
    {
        $this->realKeys();
        $sent = [];
        $sender = $this->sender($sent, [
            new Response(201), new Response(429, ['Retry-After' => '120']), new Response(503),
            new ConnectException('cURL error para '.self::ENDPOINT, new Request('POST', self::ENDPOINT)),
            new Response(302, ['Location' => 'http://127.0.0.1/']), new Response(410),
        ]);
        $device = $this->device();
        $send = fn () => $sender->send($device, ['notification' => ['title' => 'Ana enviou uma mensagem']], ['urgency' => 'high', 'topic' => 'abc']);
        $logged = [];
        Log::listen(function ($entry) use (&$logged): void {
            $logged[] = $entry->message.json_encode($entry->context);
        });

        $this->assertSame('sent', $send()['status']);
        $this->assertSame(['status' => 'retry', 'retry_after' => 120], $send());
        $this->assertSame('retry', $send()['status']);
        $this->assertSame('retry', $send()['status']);
        // Redirecionamento não é seguido: conta como recusa.
        $this->assertSame('failed', $send()['status']);
        $this->assertSame(1, $device->fresh()->failures);
        $this->assertSame('gone', $send()['status']);
        $this->assertDatabaseCount('push_subscriptions', 0);

        $this->assertCount(6, $sent);
        $request = $sent[0]['request'];
        $this->assertSame('aes128gcm', $request->getHeaderLine('Content-Encoding'));
        $this->assertSame('high', $request->getHeaderLine('Urgency'));
        $this->assertStringStartsWith('vapid t=', $request->getHeaderLine('Authorization'));
        $this->assertStringNotContainsString('Ana', (string) $request->getBody());
        $this->assertNotEmpty($logged);
        $this->assertStringNotContainsString('segredo-do-aparelho', implode('', $logged));
    }

    public function test_device_that_is_always_refused_is_forgotten(): void
    {
        $this->realKeys();
        $sent = [];
        $sender = $this->sender($sent, array_fill(0, 5, new Response(403)));
        $device = $this->device();
        $statuses = array_map(fn () => $sender->send($device, ['notification' => []])['status'], range(1, 5));

        $this->assertSame(['failed', 'failed', 'failed', 'failed', 'gone'], $statuses);
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_person_sends_a_test_to_their_own_device(): void
    {
        $this->realKeys();
        $sent = [];
        $this->app->instance(PushSender::class, $this->sender($sent, [new Response(201)]));
        $device = $this->device();

        $this->actingAs($this->user(), 'sanctum')->postJson("/api/v1/me/push/devices/{$device->id}/test")->assertNotFound();
        $this->actingAs($device->user, 'sanctum')->postJson("/api/v1/me/push/devices/{$device->id}/test")->assertOk()->assertJsonPath('data.status', 'sent');
        $this->assertCount(1, $sent);
    }

    private function realKeys(): void
    {
        try {
            $keys = VAPID::createVapidKeys();
        } catch (\Throwable) {
            $this->markTestSkipped('Defina OPENSSL_CONF: sem ele, este PHP não cria chaves.');
        }
        config(['push.public_key' => $keys['publicKey'], 'push.private_key' => $keys['privateKey']]);
    }

    private function sender(array &$sent, array $answers): PushSender
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::history($sent));

        return new PushSender(new Client(['handler' => $stack, 'http_errors' => false]));
    }

    private function device(): PushSubscription
    {
        return PushSubscription::create([
            'user_id' => $this->user()->id, 'endpoint' => self::ENDPOINT, 'endpoint_hash' => PushSubscription::hash(self::ENDPOINT),
            'public_key' => self::KEYS['p256dh'], 'auth_token' => self::KEYS['auth'],
        ]);
    }

    private function register(string $endpoint = self::ENDPOINT)
    {
        // `expirationTime` vem do navegador e é ignorado.
        return $this->postJson('/api/v1/me/push/devices', ['endpoint' => $endpoint, 'expirationTime' => null, 'keys' => self::KEYS, 'name' => 'Chrome no Android']);
    }

    private function user(): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'created_at' => now()->subWeek()]);
        $user->assignRole('user');

        return $user;
    }
}
