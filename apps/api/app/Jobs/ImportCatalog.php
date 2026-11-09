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
use Throwable;

class ImportCatalog implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $tries = 20;

    public array $backoff = [5, 15, 60, 120];

    public function __construct(public int $runId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('catalog-import:'.$this->runId))->releaseAfter(10)->expireAfter(90)];
    }

    public function handle(): void
    {
        $run = ImportRun::find($this->runId);
        if (! $run || in_array($run->status, ['completed', 'cancelled', 'failed'], true)) {
            return;
        }
        if (! $run->user?->can($run->kind.'.import')) {
            $run->update(['status' => 'failed', 'error' => 'Import permission is no longer available.']);

            return;
        }
        $previousProvider = config('services.anime.provider');
        config(['services.anime.provider' => $run->source]);
        try {
            if ($run->source === 'anilist' && app()->isProduction() && ! config('services.anilist.public_use_approved')) {
                $run->update(['status' => 'failed', 'error' => 'Public use of this provider must be approved before importing.']);

                return;
            }
            $claimed = ImportRun::whereKey($run->id)->whereIn('status', ['queued', 'running'])->update(['status' => 'running', 'error' => null]);
            if (! $claimed) {
                return;
            }
            if ($run->kind === 'anime') {
                $count = app(AnimeService::class)->importPageAnime($run->parameters['page'] ?? 1, $run->parameters['limit'] ?? 10);
                $hasNext = false;
            } else {
                $result = app(CharacterService::class)->importCharactersPage($run->parameters['external_id'], $run->next_page);
                $count = $result['imported'];
                $hasNext = $result['has_next_page'];
            }
            if ($count === -1 && $run->kind === 'character') {
                $run->update(['status' => 'failed', 'error' => 'The anime is not present in the local catalog.']);

                return;
            }
            ImportRun::whereKey($run->id)->where('status', '!=', 'cancelled')->update([
                'status' => $hasNext ? 'queued' : 'completed',
                'next_page' => $run->next_page + 1,
                'imported_count' => $run->imported_count + max(0, $count),
            ]);
            if ($hasNext) {
                $this->release(2);
            }
        } catch (AnimeProviderException $exception) {
            ImportRun::whereKey($run->id)->where('status', '!=', 'cancelled')->update(['status' => 'queued', 'error' => 'Provider temporarily unavailable.']);
            $this->release($exception->retryAfter ?? 30);
        } catch (ConnectionException|RequestException $exception) {
            ImportRun::whereKey($run->id)->where('status', '!=', 'cancelled')->update(['status' => 'queued', 'error' => 'Provider temporarily unavailable.']);
            throw $exception;
        } finally {
            config(['services.anime.provider' => $previousProvider]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        ImportRun::whereKey($this->runId)->whereNotIn('status', ['completed', 'cancelled'])->update([
            'status' => 'failed', 'error' => 'Import failed after retries. Check the server logs.',
        ]);
    }
}
