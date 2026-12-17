<?php

namespace App\Jobs;

use App\Models\AccountExport;
use App\Notifications\AccountExportReady;
use App\Services\AccountExporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Gera o arquivo de "baixar meus dados" e avisa por e-mail quando fica pronto. */
class ExportAccountData implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $exportId)
    {
        $this->afterCommit();
    }

    public function handle(AccountExporter $exporter): void
    {
        $export = AccountExport::with('user')->find($this->exportId);
        if (! $export || $export->status !== AccountExport::PENDING || ! $export->user) {
            return;
        }
        $path = $exporter->build($export->user);
        // Só o arquivo mais novo fica guardado.
        AccountExport::where('user_id', $export->user_id)->whereKeyNot($export->id)->whereNotNull('path')->get()
            ->each(function (AccountExport $old): void {
                Storage::disk('local')->delete($old->path);
                $old->forceFill(['path' => null, 'status' => $old->status === AccountExport::READY ? AccountExport::EXPIRED : $old->status])->save();
            });
        $export->forceFill([
            'status' => AccountExport::READY, 'path' => $path, 'size' => Storage::disk('local')->size($path),
            'expires_at' => now()->addHours(AccountExport::HOURS_AVAILABLE),
        ])->save();
        $export->user->notify(new AccountExportReady($export));
    }

    public function failed(?Throwable $exception): void
    {
        AccountExport::whereKey($this->exportId)->where('status', AccountExport::PENDING)->update(['status' => AccountExport::FAILED]);
    }
}
