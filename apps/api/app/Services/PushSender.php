<?php

namespace App\Services;

use App\Models\PushSubscription;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Entrega a notificação cifrada ao serviço do aparelho (Google, Apple, Mozilla ou Microsoft).
 * Nada daqui leva o endereço do aparelho para o log: quem o tem identifica a pessoa.
 */
class PushSender
{
    public const SENT = 'sent';

    /** O aparelho desativou as notificações; o cadastro já foi apagado. */
    public const GONE = 'gone';

    /** Serviço fora do ar ou ocupado: vale tentar mais tarde. */
    public const RETRY = 'retry';

    public const FAILED = 'failed';

    /** Recusas seguidas (chave trocada, cadastro estragado) até esquecer o aparelho. */
    private const MAX_FAILURES = 5;

    public function __construct(private ?ClientInterface $client = null) {}

    public static function enabled(): bool
    {
        return config('push.public_key') !== null && config('push.private_key') !== null;
    }

    /** Só HTTPS, na porta padrão e nos serviços conhecidos. */
    public static function allowsEndpoint(string $endpoint): bool
    {
        if (! preg_match('#\Ahttps://([a-z0-9.-]+)(?::443)?/[\x21-\x7e]*\z#i', $endpoint, $match)) {
            return false;
        }
        $host = strtolower($match[1]);
        foreach (config('push.hosts') as $allowed) {
            if (str_starts_with($allowed, '.') ? str_ends_with($host, $allowed) : $host === $allowed) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{urgency?: string, topic?: string}  $options
     * @return array{status: string, retry_after: int}
     */
    public function send(PushSubscription $device, array $payload, array $options = []): array
    {
        if (! self::allowsEndpoint($device->endpoint)) {
            return $this->refused($device, 'endereço não aceito');
        }
        try {
            $push = new WebPush(
                ['VAPID' => ['subject' => config('push.subject'), 'publicKey' => config('push.public_key'), 'privateKey' => config('push.private_key')]],
                // Um dia depois, o aviso já não interessa.
                ['TTL' => 86400, 'urgency' => 'normal', ...$options],
                $this->client ?? $this->httpClient(), new HttpFactory, new HttpFactory,
            );
            $report = $push->sendOneNotification(
                new Subscription($device->endpoint, $device->public_key, $device->auth_token, ContentEncoding::aes128gcm),
                json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            );
        } catch (\Throwable $error) {
            // Chave fora da curva, texto grande demais ou OpenSSL sem configuração.
            return $this->refused($device, class_basename($error));
        }

        $response = $report->getResponse();
        $status = $response?->getStatusCode();

        return match (true) {
            $status !== null && $status >= 200 && $status < 300 => $this->delivered($device),
            $status === 404 || $status === 410 => $this->gone($device),
            $status === null || $status === 429 || $status >= 500 => ['status' => self::RETRY, 'retry_after' => self::retryAfter($response)],
            default => $this->refused($device, 'HTTP '.$status),
        };
    }

    private function delivered(PushSubscription $device): array
    {
        $device->forceFill(['last_used_at' => now(), 'failures' => 0])->save();

        return ['status' => self::SENT, 'retry_after' => 0];
    }

    private function gone(PushSubscription $device): array
    {
        $device->delete();

        return ['status' => self::GONE, 'retry_after' => 0];
    }

    private function refused(PushSubscription $device, string $reason): array
    {
        Log::warning('Notificação recusada pelo serviço do aparelho.', [
            'device_id' => $device->id, 'service' => parse_url($device->endpoint, PHP_URL_HOST), 'reason' => $reason,
        ]);
        if ($device->failures + 1 >= self::MAX_FAILURES) {
            return $this->gone($device);
        }
        $device->increment('failures');

        return ['status' => self::FAILED, 'retry_after' => 0];
    }

    /** `Retry-After` em segundos ou em data; no máximo uma hora. */
    private static function retryAfter(?ResponseInterface $response): int
    {
        $value = trim($response?->getHeaderLine('Retry-After') ?? '');
        $seconds = ctype_digit($value) ? (int) $value : ($value === '' ? 0 : (int) strtotime($value) - time());

        return max(0, min(3600, $seconds));
    }

    private function httpClient(): ClientInterface
    {
        $bundle = base_path('cacert.pem');

        // Dez aparelhos lentos ainda cabem nos 60 segundos do worker.
        return new Client([
            'connect_timeout' => 2, 'timeout' => 4, 'allow_redirects' => false, 'http_errors' => false,
            'verify' => is_file($bundle) ? $bundle : true,
        ]);
    }
}
