<?php

namespace App\Console\Commands;

use App\Contracts\AnimeProvider;
use App\Models\Anime;
use App\Models\AnimeRelationImport;
use App\Services\AnimeService;
use App\Services\FranchiseService;
use Illuminate\Console\Command;

class ImportAnimeRelations extends Command
{
    protected $signature = 'anime:import-relations';

    protected $description = 'Importa relations de animes do provider (cria relacionados ausentes e vincula)';

    public function __construct(private AnimeProvider $provider)
    {
        parent::__construct();
    }

    public function handle(AnimeService $animeService, FranchiseService $franchiseService): int
    {
        $this->info('Importando relations do provider '.$this->provider->name.'...');

        $import = AnimeRelationImport::firstOrCreate(
            ['name' => $this->provider->name],
            ['last_imported' => 0]
        );

        $anime = Anime::forActiveProvider()
            ->where('id', '>', $import->last_imported)
            ->orderBy('id')
            ->first();

        if (! $anime) {
            $this->warn('Nenhum anime pendente para importar relations.');

            return self::SUCCESS;
        }

        $this->info("Relations de {$anime->title} ({$anime->external_id})...");

        try {
            $result = $animeService->importAnimeRelations($anime->external_id);
        } catch (\RuntimeException $e) {
            if (str_contains(strtolower($e->getMessage()), 'too many requests')) {
                $this->warn(
                    'Rate limit do AniList (429). Progresso mantido em last_imported='.$import->last_imported.'.'
                );

                return self::SUCCESS;
            }

            $this->error('Falha na API: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($result['linked'] === -1) {
            $this->warn('Anime de origem não encontrado no catálogo.');

            return self::SUCCESS;
        }

        $import->update([
            'last_imported' => $anime->id,
        ]);

        $franchiseService->rebuild(config('services.anime.provider'));

        $this->info(
            "Relations: {$result['linked']} vínculo(s), {$result['created']} anime(s) criado(s). Franquias atualizadas."
        );

        return self::SUCCESS;
    }
}
