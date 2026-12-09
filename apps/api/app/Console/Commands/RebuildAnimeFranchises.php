<?php

namespace App\Console\Commands;

use App\Services\FranchiseService;
use Illuminate\Console\Command;

class RebuildAnimeFranchises extends Command
{
    protected $signature = 'anime:rebuild-franchises
        {--source= : Provider source (defaults to active ANIME_PROVIDER)}
        {--dry-run : Só simula e relata para onde cada anime iria, sem gravar}';

    protected $description = 'Recalcula franchise_id a partir de anime_relations (SEQUEL/PREQUEL/...). Rode após importar relations.';

    /** @var list<string> */
    protected $aliases = ['anime:rebuild'];

    public function handle(FranchiseService $franchiseService): int
    {
        $source = $this->option('source') ?: config('services.anime.provider');

        $this->info("Reconstruindo franquias para source={$source}...");

        $updated = $franchiseService->rebuild(
            $source,
            fn (string $message) => $this->line("  · {$message}"),
            (bool) $this->option('dry-run'),
        );

        $this->info($this->option('dry-run')
            ? "Simulação concluída: {$updated} anime(s) seriam atualizado(s); nada foi gravado."
            : "{$updated} anime(s) atualizado(s).");

        return self::SUCCESS;
    }
}
