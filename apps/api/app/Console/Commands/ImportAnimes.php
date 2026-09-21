<?php

namespace App\Console\Commands;

use App\Models\AnimeImport;
use App\Services\AnimeService;
use Illuminate\Console\Command;

class ImportAnimes extends Command
{
    protected $signature = 'anime:import';

    protected $description;

    public function __construct()
    {
        parent::__construct();

        $this->description = 'Importa ' . config('services.anime.limit', 10) . ' animes do Jikan para o banco local';
    }

    public function handle(AnimeService $animeService): int
    {
        $import = AnimeImport::firstOrCreate(
            ['name' => 'jikan_animes'],
            ['last_page' => 0]
        );

        $page = $import->last_page + 1;

        $this->info("Importando página {$page}...");

        $importados = $animeService->importPage(
            page: $page,
            limit: 10
        );

        if ($importados === 0) {
            $this->warn(
                'Nenhum anime novo foi importado.'
            );

            return self::SUCCESS;
        }

        $import->update([
            'last_page' => $page,
        ]);

        $this->info(
            "{$importados} animes importados com sucesso."
        );

        return self::SUCCESS;
    }
}
