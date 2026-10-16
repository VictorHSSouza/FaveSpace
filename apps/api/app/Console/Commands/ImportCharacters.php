<?php

namespace App\Console\Commands;

use App\Contracts\CharacterProvider;
use App\Models\Anime;
use App\Models\CharacterImport;
use App\Services\CharacterService;
use Illuminate\Console\Command;

class ImportCharacters extends Command
{
    protected $signature = 'character:import';

    protected $description = 'Importa os personagens de animes do Provider para o banco local';

    private CharacterProvider $characterProvider;

    public function __construct(CharacterProvider $characterProvider) {
        parent::__construct();

        $this->characterProvider = $characterProvider;
        $this->description = 'Importa os personagens de animes do ' . $this->characterProvider->name . ' para o banco local';
    }

    public function handle(CharacterService $characterService): int
    {
        $this->info('Importando personagens de animes do ' . $this->characterProvider->name . ' para o banco local...');

        $import = CharacterImport::firstOrCreate(
            ['name' => $this->characterProvider->name],
            ['last_imported' => 0]
        );

        $ImportAnime = Anime::where('id', $import->last_imported + 1)->first();

        if (!$ImportAnime) {
            $this->warn(
                'Nenhum anime encontrado para importar personagens.'
            );
            
            if(!Anime::max('id') > $import->last_imported) {
                $import->update([
                    'last_imported' => $import->last_imported + 1,
                ]);
            } else{
                $this->warn(
                    'Não há mais animes para importar personagens.'
            );
                return self::SUCCESS;
            }
        }

        $this->info("Importando personagens do anime {$ImportAnime->title} ({$ImportAnime->mal_id})...");

        $importados = $characterService->importCharacters($ImportAnime->mal_id);

        if ($importados === -1) {
            $this->warn(
                'Não há mais personagens para importar.'
            );

            return self::SUCCESS;
        }

        $import->update([
            'last_imported' => $import->last_imported + 1,
        ]);

        if ($importados === 0) {
            $this->warn(
                'Nenhum personagem novo foi importado.'
            );

            return self::SUCCESS;
        }

        $this->info(
            "{$importados} personagens importados com sucesso."
        );

        return self::SUCCESS;
    }
}
