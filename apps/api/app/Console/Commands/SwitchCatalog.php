<?php

namespace App\Console\Commands;

use App\Models\CatalogMatch;
use App\Services\Catalog\CatalogSwitcher;
use Illuminate\Console\Command;

/**
 * Troca a fonte do catálogo mantendo bibliotecas, notas, tiers e resenhas. Sem `--apply`, só simula
 * e mostra o que mudaria. Aplicar exige backup antes e os serviços parados; depois, mudar
 * ANIME_PROVIDER no ambiente.
 */
class SwitchCatalog extends Command
{
    protected $signature = 'catalog:switch {target : mal ou tmdb} {--apply : Grava a troca (sem isto, só simula)}';

    protected $description = 'Troca a fonte do catálogo mantendo os IDs internos (simula por padrão)';

    public function handle(CatalogSwitcher $switcher): int
    {
        $target = (string) $this->argument('target');
        $from = (string) config('services.anime.provider');
        if (! in_array($target, CatalogMatch::TARGETS, true) || $target === $from) {
            $this->error('Fonte inválida: use mal ou tmdb, diferente da fonte em uso.');

            return self::INVALID;
        }
        $apply = (bool) $this->option('apply');
        if ($apply && ! $this->confirm("Gravar a troca de {$from} para {$target}? Faça o backup e pare os serviços antes.")) {
            return self::FAILURE;
        }

        $result = $switcher->switch($target, $from, $apply, fn (string $line) => $this->line($line));

        $this->info(($apply ? 'Trocados: ' : 'Simulação: seriam trocados ').$result['switched'].' animes.');
        if ($result['missing'] > 0) {
            $this->warn("{$result['missing']} pares ainda sem dados baixados (rode catalog:fetch).");
        }
        foreach ($result['skipped'] as $line) {
            $this->warn($line);
        }
        if ($result['new_entries'] !== []) {
            $this->warn('Franquias que se dividiriam, com uma entrada nova para quem tinha temporada com registro nelas:');
            foreach ($result['new_entries'] as $line) {
                $this->line("  {$line}");
            }
        }
        $this->table(['Tabela', 'Antes', 'Depois'], collect($result['counts'])->map(fn ($pair, $table) => [$table, ...$pair])->values()->all());
        $lost = collect($result['counts'])->filter(fn ($pair) => $pair[1] < $pair[0]);
        if ($lost->isNotEmpty()) {
            $this->error('Os totais diminuiriam: '.$lost->keys()->implode(', ').'.');

            return self::FAILURE;
        }
        if ($apply) {
            $this->info("Feito. Mude ANIME_PROVIDER para {$target} e reinicie os serviços.");
        }

        return self::SUCCESS;
    }
}
