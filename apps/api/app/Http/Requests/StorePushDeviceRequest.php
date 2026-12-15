<?php

namespace App\Http\Requests;

use App\Services\PushSender;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** O corpo é o `PushSubscription.toJSON()` do navegador, com um nome para o aparelho. */
class StorePushDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:2000', function (string $attribute, mixed $value, Closure $fail): void {
                if (! PushSender::allowsEndpoint((string) $value)) {
                    $fail('Este navegador usa um serviço de notificações que não é aceito.');
                }
            }],
            'keys' => ['required', 'array'],
            // Ponto P-256 sem compressão (65 bytes, começa em 0x04) e segredo de 16 bytes.
            'keys.p256dh' => ['required', 'string', 'max:120', $this->bytes(65, "\x04")],
            'keys.auth' => ['required', 'string', 'max:40', $this->bytes(16)],
            'name' => ['sometimes', 'nullable', 'string', 'max:60'],
        ];
    }

    private function bytes(int $length, string $prefix = ''): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($length, $prefix): void {
            $decoded = base64_decode(strtr((string) $value, '-_', '+/'), true);
            if ($decoded === false || strlen($decoded) !== $length || ! str_starts_with($decoded, $prefix)) {
                $fail('A chave do aparelho é inválida.');
            }
        };
    }
}
