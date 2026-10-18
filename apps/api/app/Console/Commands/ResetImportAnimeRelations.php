<?php

namespace App\Console\Commands;

use App\Contracts\AnimeProvider;
use App\Models\AnimeRelationImport;
use Illuminate\Console\Command;

class ResetImportAnimeRelations extends Command
{
    protected $signature = 'anime:reset-import-relations';

    protected $description = 'Reseta o progresso da importação de relations de animes';

    public function __construct(private AnimeProvider $provider)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('Resetando progresso de relations do '.$this->provider->name.'...');

        AnimeRelationImport::where('name', $this->provider->name)->update([
            'last_imported' => 0,
        ]);

        $this->info('Progresso resetado com sucesso.');

        return self::SUCCESS;
    }
}
