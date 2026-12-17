<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ExportAccountData;
use App\Models\AccountExport;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountExportController extends Controller
{
    /** Um pedido a cada 24 horas: gerar o arquivo lê a conta inteira. */
    public const COOLDOWN_HOURS = 24;

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $export = DB::transaction(function () use ($user): ?AccountExport {
            User::lockForUpdate()->findOrFail($user->id);
            if ($this->latest($user)?->created_at?->gt(now()->subHours(self::COOLDOWN_HOURS))) {
                return null;
            }
            $export = AccountExport::create(['user_id' => $user->id, 'status' => AccountExport::PENDING]);
            ExportAccountData::dispatch($export->id);

            return $export;
        });
        abort_if($export === null, 429, 'You can request your data once every '.self::COOLDOWN_HOURS.' hours.');

        return response()->json(['data' => $this->present($user)], 202);
    }

    public function download(Request $request): StreamedResponse
    {
        $export = $this->latest($request->user());
        abort_unless($export?->isDownloadable() && Storage::disk('local')->exists($export->path), 404);

        return Storage::disk('local')->download($export->path, 'favespace-dados-'.$export->created_at->format('Y-m-d').'.zip', [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function latest(User $user): ?AccountExport
    {
        return AccountExport::where('user_id', $user->id)->latest('id')->first();
    }

    /** @return array<string, mixed> */
    private function present(User $user): array
    {
        $export = $this->latest($user);
        $status = $export?->status === AccountExport::READY && ! $export->isDownloadable() ? AccountExport::EXPIRED : $export?->status;
        $next = $export?->created_at?->copy()->addHours(self::COOLDOWN_HOURS);

        return [
            'status' => $status,
            'requested_at' => $export?->created_at,
            'expires_at' => $status === AccountExport::READY ? $export->expires_at : null,
            'size' => $status === AccountExport::READY ? $export->size : null,
            'can_request' => $next === null || $next->isPast(),
            'next_request_at' => $next?->isFuture() ? $next : null,
        ];
    }
}
