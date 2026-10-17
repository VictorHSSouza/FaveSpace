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

    public function __construct(CharacterProvider $characterProvider)
    {
        parent::__construct();

        $this->characterProvider = $characterProvider;
        $this->description = 'Importa os personagens de animes do '.$this->characterProvider->name.' para o banco local';
    }

    public function handle(CharacterService $characterService): int
    {
        $this->info('Importando personagens de animes do '.$this->characterProvider->name.' para o banco local...');

        $import = CharacterImport::firstOrCreate(
            ['name' => $this->characterProvider->name],
            [
                'last_imported' => 0,
                'last_character_page' => 0,
            ]
        );

        $importAnime = Anime::forActiveProvider()
            ->where('id', '>', $import->last_imported)
            ->orderBy('id')
            ->first();

        if (! $importAnime) {
            $this->warn('Nenhum anime encontrado para importar personagens.');

            return self::SUCCESS;
        }

        $pagesPerRun = max(1, (int) config('services.character.pages_per_run', 1));
        $totalImported = 0;

        for ($i = 0; $i < $pagesPerRun; $i++) {
            $page = (int) $import->last_character_page + 1;

            $this->info(
                "Importando personagens do anime {$importAnime->title} ({$importAnime->external_id}) página {$page}..."
            );

            try {
                $result = $characterService->importCharactersPage(
                    $importAnime->external_id,
                    $page
                );
            } catch (\RuntimeException $e) {
                if (str_contains(strtolower($e->getMessage()), 'too many requests')) {
                    $this->warn(
                        'Rate limit do AniList (429). Progresso mantido na página '.$import->last_character_page.'. Tente de novo em alguns segundos.'
                    );

                    return self::SUCCESS;
                }

                $this->error('Falha na API: '.$e->getMessage());

                return self::FAILURE;
            }

            if ($result['imported'] === -1) {
                $this->warn('Anime não encontrado no catálogo local.');

                return self::SUCCESS;
            }

            $totalImported += $result['imported'];

            if ($result['has_next_page']) {
                $import->update([
                    'last_character_page' => $page,
                ]);
                $import->refresh();

                if ($i < $pagesPerRun - 1) {
                    usleep(750_000);
                }

                continue;
            }

            $import->update([
                'last_imported' => $importAnime->id,
                'last_character_page' => 0,
            ]);

            $this->info(
                $totalImported > 0
                    ? "{$totalImported} personagens importados. Anime concluído."
                    : 'Nenhum personagem nesta página. Anime concluído.'
            );

            return self::SUCCESS;
        }

        $this->info(
            "{$totalImported} personagens importados (ainda há mais páginas neste anime)."
        );

        return self::SUCCESS;
    }
}
