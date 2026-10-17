<?php

namespace App\Console\Commands;

use App\Contracts\CharacterProvider;
use App\Models\CharacterImport;
use Illuminate\Console\Command;

class ResetImportCharacters extends Command
{

    protected $signature = 'character:reset-import';
    protected $description = 'Resetando o progresso da importação de personagens do Provider para o banco local';

    private CharacterProvider $provider;

    public function __construct(CharacterProvider $provider)
    {
        parent::__construct();
        $this->provider = $provider;
    }

    public function handle(): int
    {
        $this->info('Resetando o progresso da importação de personagens do ' . $this->provider->name . '...');
        CharacterImport::where('name', $this->provider->name)->update([
            'last_imported' => 0,
            'last_character_page' => 0,
        ]);
        $this->info('Progresso da importação resetado com sucesso.');

        return self::SUCCESS;
    }
}
