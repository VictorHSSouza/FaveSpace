<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class MailpitDeliveryTest extends TestCase
{
    public function test_real_queue_delivers_verification_resend_and_password_reset_to_local_smtp(): void
    {
        if (getenv('FAVESPACE_TEST_MAILPIT') !== '1') {
            $this->markTestSkipped('Start compose.mailpit.yml and set FAVESPACE_TEST_MAILPIT=1.');
        }
        $previous = DB::getDefaultConnection();
        $file = tempnam(sys_get_temp_dir(), 'favespace_mail_');
        config([
            'database.connections.mailpit_test' => array_merge(config('database.connections.sqlite'), ['database' => $file, 'url' => null]),
            'queue.default' => 'database', 'queue.connections.database.connection' => 'mailpit_test',
            'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1025,
            'mail.mailers.smtp.scheme' => 'smtp', 'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.username' => null, 'mail.mailers.smtp.password' => null,
            'mail.mailers.smtp.timeout' => 5,
        ]);
        DB::setDefaultConnection('mailpit_test');
        Http::allowStrayRequests(['http://127.0.0.1:8025/*']);
        try {
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'mailpit_test', '--force' => true, '--no-interaction' => true]), Artisan::output());
            $this->seed(RolesAndPermissionsSeeder::class);
            $email = 'backend-'.Str::lower(Str::random(16)).'@example.test';
            $registration = $this->postJson('/api/v1/register', ['name' => 'SMTP integration', 'username' => 'smtp_'.Str::lower(Str::random(12)), 'email' => $email, 'password' => 'password123', 'password_confirmation' => 'password123', 'accept_terms' => true, 'minimum_age' => true])->assertCreated();
            $this->assertDatabaseCount('jobs', 1);
            $this->worker();
            $first = $this->message($email, 1);
            $verification = $this->link($first, '/email/verify/');
            $this->withToken($registration->json('token'))->postJson('/api/v1/email/verification-notification')->assertOk();
            $this->worker();
            $this->message($email, 2);
            $parts = parse_url($verification);
            $this->getJson($parts['path'].'?'.$parts['query'])->assertOk();
            $this->assertTrue(User::where('email', $email)->firstOrFail()->hasVerifiedEmail());
            $this->postJson('/api/v1/password/forgot', ['email' => $email])->assertOk();
            $this->worker();
            $reset = $this->link($this->message($email, 3), '/reset-password?');
            $this->assertStringStartsWith(config('services.frontend_url').'/reset-password?', $reset);
            parse_str(parse_url($reset, PHP_URL_QUERY), $query);
            $this->postJson('/api/v1/password/reset', [...$query, 'password' => 'changedpassword123', 'password_confirmation' => 'changedpassword123'])->assertOk();
            $this->assertDatabaseCount('personal_access_tokens', 0);
            $this->assertDatabaseCount('failed_jobs', 0);
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('mailpit_test');
            unlink($file);
        }
    }

    private function worker(): void
    {
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0, '--tries' => 1, '--timeout' => 60]), Artisan::output());
        $this->assertDatabaseCount('jobs', 0);
    }

    private function message(string $email, int $expected): array
    {
        $deadline = microtime(true) + 5;
        do {
            $messages = Http::timeout(2)->get('http://127.0.0.1:8025/api/v1/search', ['query' => 'to:'.$email])->throw()->json('messages', []);
            if (count($messages) >= $expected) {
                return Http::timeout(2)->get('http://127.0.0.1:8025/api/v1/message/'.$messages[0]['ID'])->throw()->json();
            }
            usleep(100000);
        } while (microtime(true) < $deadline);
        $this->fail('Mailpit did not receive the expected messages for the isolated recipient.');
    }

    private function link(array $message, string $path): string
    {
        preg_match_all('/href="([^"]+)"/', $message['HTML'], $matches);
        foreach ($matches[1] as $url) {
            $url = html_entity_decode($url);
            if (str_contains($url, $path)) {
                return $url;
            }
        }
        $this->fail('Expected action link missing from delivered email.');
    }
}
