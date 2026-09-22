<?php

namespace App\Console\Commands;

use App\Models\AnimeImport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

class ResetImportAnimes extends Command
{
    protected $signature = 'anime:reset-import';

    protected $description = 'Reseta o progresso da importação de animes do Jikan para o banco local';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Resetando o progresso da importação de animes do Jikan...');
        AnimeImport::where('name', 'jikan_animes')->update(['last_page' => 0]);
        $this->info('Progresso da importação resetado com sucesso.');

        return self::SUCCESS;
    }
}
