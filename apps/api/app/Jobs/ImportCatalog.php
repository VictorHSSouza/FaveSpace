<?php

namespace App\Jobs;

use App\Models\ImportRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ImportCatalog implements ShouldQueue
{
    use Queueable;

    /** Legacy messages may already have exhausted the previous page-based attempt counter. */
    public int $tries = 0;

    public int $timeout = 60;

    public array $backoff = [5, 15, 60, 120];

    public function __construct(public int $runId) {}

    public function handle(): void
    {
        DB::transaction(function (): void {
            $run = ImportRun::lockForUpdate()->find($this->runId);
            if ($run && in_array($run->status, ['queued', 'running'], true)) {
                ImportCatalogPage::enqueue($run->id, $run->next_page);
            }
        });
    }
}
