<?php

namespace App\Console\Commands;

use App\Contracts\AnimeProvider;
use App\Models\AnimeImport;
use App\Services\AniListClient;
use App\Services\AnimeService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

class ImportAnimes extends Command
{
    private const ANILIST_START_YEAR = 1917;

    protected $signature = 'anime:import';

    protected $description = 'Importa animes do Provider para o banco local';

    private AnimeProvider $provider;

    public function __construct(AnimeProvider $provider)
    {
        parent::__construct();

        $this->provider = $provider;
        $this->description = 'Importa '.config('services.anime.limit', 10).' animes do '.$this->provider->name.' para o banco local';
    }

    public function handle(AnimeService $animeService): int
    {
        $import = AnimeImport::firstOrCreate(
            ['name' => $this->provider->name],
            ['last_page' => 0]
        );

        if ($this->provider instanceof AniListClient) {
            return $this->importAniList($animeService, $import);
        }

        $page = $import->last_page + 1;
        $this->info("Importando página {$page} do provider {$this->provider->name}...");

        try {
            $importados = $animeService->importPageAnime(page: $page, limit: 10);
        } catch (ConnectionException $e) {
            return $this->connectionFailure($e);
        } catch (RequestException $e) {
            $this->error('Falha na API do provider: '.$e->getMessage());

            return self::FAILURE;
        }

        return $this->finishPage($import, $page, $importados);
    }

    private function importAniList(AnimeService $animeService, AnimeImport $import): int
    {
        if ($import->cursor_year === null) {
            // Previous page-based import hit AniList's 5000-depth cap — restart by year.
            $import->update([
                'cursor_year' => self::ANILIST_START_YEAR,
                'last_page' => 0,
            ]);
            $import->refresh();
        }

        $maxYear = (int) date('Y') + 1;
        $year = (int) $import->cursor_year;
        $page = (int) $import->last_page + 1;

        while ($year <= $maxYear) {
            $this->info("Importando anilist {$year} página {$page}...");

            try {
                $importados = $animeService->importPageAnime(
                    page: $page,
                    limit: 10,
                    year: $year,
                );
            } catch (ConnectionException $e) {
                return $this->connectionFailure($e);
            } catch (RequestException|\RuntimeException $e) {
                $this->error('Falha na API do AniList: '.$e->getMessage());

                return self::FAILURE;
            }

            if ($importados !== -1) {
                return $this->finishPage($import, $page, $importados, $year);
            }

            $year++;
            $page = 1;
            $import->update([
                'cursor_year' => $year,
                'last_page' => 0,
            ]);

            if ($year <= $maxYear) {
                $this->line("Ano esgotado. Avançando para {$year}...");
            }
        }

        $this->warn('Não há mais animes para importar.');

        return self::SUCCESS;
    }

    private function finishPage(
        AnimeImport $import,
        int $page,
        int $importados,
        ?int $year = null,
    ): int {
        if ($importados === -1) {
            $this->warn('Não há mais animes para importar.');

            return self::SUCCESS;
        }

        $payload = ['last_page' => $page];

        if ($year !== null) {
            $payload['cursor_year'] = $year;
        }

        $import->update($payload);

        if ($importados === 0) {
            $this->warn('Nenhum anime novo foi importado.');

            return self::SUCCESS;
        }

        $this->info("{$importados} animes importados com sucesso.");

        return self::SUCCESS;
    }

    private function connectionFailure(ConnectionException $e): int
    {
        $this->error('Falha de conexão com o provider: '.$e->getMessage());
        $this->line('Se for erro de SSL (cURL 60), configure curl.cainfo / openssl.cafile no php.ini com um cacert.pem válido.');

        return self::FAILURE;
    }
}
