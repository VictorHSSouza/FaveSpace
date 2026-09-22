<?php

namespace App\Console\Commands;

use App\Contracts\AnimeProvider;
use App\Models\AnimeImport;
use App\Services\AnimeService;
use Illuminate\Console\Command;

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

        $this->info("Importando página {$page}...");

        $importados = $animeService->importPageAnime(
            page: $page,
            limit: 10
        );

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
