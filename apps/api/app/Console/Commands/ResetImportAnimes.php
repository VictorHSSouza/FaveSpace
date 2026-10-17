<?php

namespace App\Console\Commands;

use App\Contracts\AnimeProvider;
use App\Models\AnimeImport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

class ResetImportAnimes extends Command
{
    protected $signature = 'anime:reset-import';

    protected $description = 'Reseta o progresso da importação de animes do Provider para o banco local';

    private AnimeProvider $provider;

    public function __construct(AnimeProvider $provider)
    {
        parent::__construct();
        $this->provider = $provider;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Resetando o progresso da importação de animes do ' . $this->provider->name . '...');
        AnimeImport::where('name', $this->provider->name)->update([
            'last_page' => 0,
            'cursor_year' => null,
            'cursor_phase' => 'year',
            'cursor_status' => null,
        ]);
        $this->info('Progresso da importação resetado com sucesso.');

        return self::SUCCESS;
    }
}
