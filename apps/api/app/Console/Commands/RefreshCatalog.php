<?php

namespace App\Console\Commands;

use App\Contracts\AnimeProvider;
use App\Exceptions\AnimeProviderException;
use App\Models\Anime;
use App\Services\AnimeService;
use Illuminate\Console\Command;

/**
 * Renova os animes mais antigos da fonte em uso. Os termos do TMDB não deixam guardar dados por
 * mais de 6 meses; o agendador roda isto quando a fonte é `tmdb`.
 */
class RefreshCatalog extends Command
{
    protected $signature = 'catalog:refresh {--days= : Renova o que não muda há mais dias que isto} {--limit=40 : Animes por execução}';

    protected $description = 'Renova os dados mais antigos da fonte do catálogo';

    public function handle(AnimeProvider $provider, AnimeService $animes): int
    {
        $days = (int) ($this->option('days') ?: config('services.tmdb.refresh_after_days', 150));
        $stale = Anime::query()->where('source', $provider->name)->where('updated_at', '<', now()->subDays($days))
            ->orderBy('updated_at')->orderBy('id')->limit(max(1, (int) $this->option('limit')))->get(['id', 'external_id']);
        $refreshed = 0;
        foreach ($stale as $anime) {
            try {
                $data = $provider->getAnimeById((int) $anime->external_id);
            } catch (AnimeProviderException $exception) {
                $this->warn("Pausado: {$exception->getMessage()}");

                break;
            }
            if ($data === null) {
                // Some da fonte: marca como visto para não voltar à frente da fila.
                $anime->touch();

                continue;
            }
            $animes->upsertAnime($data)->touch();
            $refreshed++;
        }
        $this->info("Renovados: {$refreshed} de {$stale->count()}.");

        return self::SUCCESS;
    }
}
