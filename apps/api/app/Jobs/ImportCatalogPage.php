<?php

namespace App\Jobs;

use App\Exceptions\AnimeProviderException;
use App\Models\ImportRun;
use App\Services\AnimeService;
use App\Services\CharacterService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

class ImportCatalogPage implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $tries = 20;

    public array $backoff = [5, 15, 60, 120];

    public function __construct(public int $runId, public int $page = 1) {}

    public static function enqueue(int $runId, int $page, int $delay = 0): void
    {
        $connection = config('queue.connections.database.connection') ?? DB::getDefaultConnection();
        if (DB::connection($connection) !== DB::connection()) {
            throw new LogicException('Catalog queue and import progress must use the same database connection.');
        }
        self::dispatch($runId, $page)->onConnection('database')->beforeCommit()->delay($delay);
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('catalog-import:'.$this->runId))->releaseAfter(10)->expireAfter(90)];
    }

    public function handle(): void
    {
        $run = ImportRun::find($this->runId);
        if (! $run || $run->next_page !== $this->page || ! in_array($run->status, ['queued', 'running'], true)) {
            return;
        }
        if (! $run->user?->can($run->kind.'.import') || $run->user->suspended_at !== null) {
            $this->updateActive(['status' => 'failed', 'error' => 'Import permission is no longer available.']);

            return;
        }
        $previousProvider = config('services.anime.provider');
        config(['services.anime.provider' => $run->source]);
        try {
            if ($run->source === 'anilist' && app()->isProduction() && ! config('services.anilist.public_use_approved')) {
                $this->updateActive(['status' => 'failed', 'error' => 'Public use of this provider must be approved before importing.']);

                return;
            }
            if (! $this->updateActive(['status' => 'running', 'error' => null])) {
                return;
            }
            if ($run->kind === 'anime') {
                $count = app(AnimeService::class)->importPageAnime($run->parameters['page'] ?? 1, $run->parameters['limit'] ?? 10);
                $hasNext = false;
            } else {
                $result = app(CharacterService::class)->importCharactersPage($run->parameters['external_id'], $this->page);
                $count = $result['imported'];
                $hasNext = $result['has_next_page'];
            }
            if ($count === -1 && $run->kind === 'character') {
                $this->updateActive(['status' => 'failed', 'error' => 'The anime is not present in the local catalog.']);

                return;
            }
            DB::transaction(function () use ($count, $hasNext): void {
                $current = ImportRun::lockForUpdate()->find($this->runId);
                if (! $current || $current->next_page !== $this->page || ! in_array($current->status, ['queued', 'running'], true)) {
                    return;
                }
                $current->update([
                    'status' => $hasNext ? 'queued' : 'completed',
                    'next_page' => $this->page + 1,
                    'imported_count' => $current->imported_count + max(0, $count),
                ]);
                if ($hasNext) {
                    self::enqueue($current->id, $this->page + 1, 2);
                }
            });
        } catch (AnimeProviderException $exception) {
            $this->updateActive(['status' => 'queued', 'error' => 'Provider temporarily unavailable.']);
            $this->release($exception->retryAfter ?? 30);
        } catch (ConnectionException|RequestException $exception) {
            $this->updateActive(['status' => 'queued', 'error' => 'Provider temporarily unavailable.']);
            throw $exception;
        } finally {
            config(['services.anime.provider' => $previousProvider]);
        }
    }

    private function updateActive(array $attributes): int
    {
        return ImportRun::whereKey($this->runId)->where('next_page', $this->page)
            ->whereIn('status', ['queued', 'running'])->update($attributes);
    }

    public function failed(?Throwable $exception): void
    {
        $this->updateActive(['status' => 'failed', 'error' => 'Import failed after retries. Check the server logs.']);
    }
}
