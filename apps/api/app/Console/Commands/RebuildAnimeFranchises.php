<?php

namespace App\Console\Commands;

use App\Services\FranchiseService;
use Illuminate\Console\Command;

class RebuildAnimeFranchises extends Command
{
    protected $signature = 'anime:rebuild-franchises {--source= : Provider source (defaults to active ANIME_PROVIDER)}';

    protected $description = 'Recalcula franchise_id a partir de anime_relations (SEQUEL/PREQUEL/...). Rode após importar relations.';

    public function handle(FranchiseService $franchiseService): int
    {
        $source = $this->option('source') ?: config('services.anime.provider');

        $this->info("Reconstruindo franquias para source={$source}...");

        $updated = $franchiseService->rebuild($source);

        $this->info("{$updated} anime(s) atualizado(s).");

        return self::SUCCESS;
    }
}
