<?php

namespace App\Console\Commands;

use App\Contracts\AnimeProvider;
use App\Models\AnimeImport;
use App\Services\AnimeService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;

class ImportAnimes extends Command
{
    protected $signature = 'anime:import';

    protected $description = 'Importa animes do Provider para o banco local';

    private AnimeProvider $provider;

    public function __construct(AnimeProvider $provider)
    {
        parent::__construct();

        $this->provider = $provider;
        $this->description = 'Importa ' . config('services.anime.limit', 10) . ' animes do ' . $this->provider->name . ' para o banco local';
    }

    public function handle(AnimeService $animeService): int
    {
        $import = AnimeImport::firstOrCreate(
            ['name' => $this->provider->name],
            ['last_page' => 0]
        );

        $page = $import->last_page + 1;

        $this->info("Importando página {$page} do provider {$this->provider->name}...");

        try {
            $importados = $animeService->importPageAnime(
                page: $page,
                limit: 10
            );
        } catch (ConnectionException $e) {
            $this->error('Falha de conexão com o provider: '.$e->getMessage());
            $this->line('Se for erro de SSL (cURL 60), configure curl.cainfo / openssl.cafile no php.ini com um cacert.pem válido.');

            return self::FAILURE;
        }

        if ($importados === -1) {
            $this->warn(
                'Não há mais animes para importar.'
            );

            return self::SUCCESS;
        }

        $import->update([
            'last_page' => $page,
        ]);

        if ($importados === 0) {
            $this->warn(
                'Nenhum anime novo foi importado.'
            );

            return self::SUCCESS;
        }

        $this->info(
            "{$importados} animes importados com sucesso."
        );

        return self::SUCCESS;
    }
}
