<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePushDeviceRequest;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\PushNotifier;
use App\Services\PushPreferences;
use App\Services\PushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Notificações no aparelho: aparelhos da própria pessoa e o que ela quer receber. */
class PushController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $enabled = PushSender::enabled();

        return response()->json(['data' => [
            'enabled' => $enabled,
            'public_key' => $enabled ? config('push.public_key') : null,
            'preferences' => PushPreferences::for($request->user()),
            'devices' => $request->user()->pushSubscriptions()->orderByDesc('last_used_at')->orderByDesc('id')->get()
                ->map(fn (PushSubscription $device) => self::present($device))->values(),
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(array_map(fn () => ['sometimes', 'boolean'], PushPreferences::DEFAULTS));
        PushPreferences::update($request->user(), array_map(fn ($value) => filter_var($value, FILTER_VALIDATE_BOOLEAN), $data));

        return response()->json(['data' => PushPreferences::for($request->user())]);
    }

    /** Ativa neste aparelho. Se outra conta o usava, ele passa a ser de quem está pedindo. */
    public function store(StorePushDeviceRequest $request): JsonResponse
    {
        abort_unless(PushSender::enabled(), 404);
        $data = $request->validated();
        $hash = PushSubscription::hash($data['endpoint']);
        $device = DB::transaction(function () use ($request, $data, $hash): PushSubscription {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            if ($user->pushSubscriptions()->where('endpoint_hash', '<>', $hash)->count() >= config('push.max_devices')) {
                throw ValidationException::withMessages(['endpoint' => 'Você já tem '.config('push.max_devices').' aparelhos. Remova um para ativar este.']);
            }

            return PushSubscription::updateOrCreate(['endpoint_hash' => $hash], [
                'user_id' => $user->id, 'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
                'device_name' => $data['name'] ?? null, 'last_used_at' => now(), 'failures' => 0,
            ]);
        });

        return response()->json(['data' => self::present($device)], $device->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $device): JsonResponse
    {
        $request->user()->pushSubscriptions()->findOrFail($device)->delete();

        return response()->json(['message' => 'Device removed.']);
    }

    /** Envia na hora, sem passar pela fila, para a tela dizer se chegou ao serviço do aparelho. */
    public function test(Request $request, int $device, PushSender $sender): JsonResponse
    {
        abort_unless(PushSender::enabled(), 404);
        $target = $request->user()->pushSubscriptions()->findOrFail($device);
        $payload = PushNotifier::payload('As notificações estão funcionando neste aparelho.', '/configuracoes/notificacoes', 'teste');

        return response()->json(['data' => ['status' => $sender->send($target, $payload)['status']]]);
    }

    /** `fingerprint` é o SHA-256 do endereço: o navegador o compara com o dele para achar "este aparelho". */
    private static function present(PushSubscription $device): array
    {
        return [
            'id' => $device->id, 'name' => $device->device_name, 'fingerprint' => $device->endpoint_hash,
            'last_used_at' => $device->last_used_at, 'created_at' => $device->created_at,
        ];
    }
}
