<?php

namespace App\Console\Commands;

use App\Services\ListaAnimesMatcher;
use Illuminate\Console\Command;

/**
 * Primeira etapa da importação do ListaAnimes: gera o arquivo de correspondências com o catálogo,
 * para revisão do dono. Não grava nada no banco. Os arquivos têm dados pessoais e ficam fora do
 * repositório; por isso o caminho vem sempre por argumento.
 */
class MatchListaAnimes extends Command
{
    protected $signature = 'listaanimes:match
        {file : Arquivo normalizado da importação (listaanimes-importacao.json)}
        {--out= : Arquivo de saída (padrão: listaanimes-correspondencias.json na pasta do arquivo)}
        {--force : Sobrescreve a saída, inclusive escolhas feitas à mão}';

    protected $description = 'Liga as entradas do ListaAnimes aos animes do catálogo local, sem gravar no banco';

    public function handle(ListaAnimesMatcher $matcher): int
    {
        $file = (string) $this->argument('file');
        $import = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($import) || ! $this->valid($import)) {
            $this->error("Arquivo de importação ausente ou inválido: {$file}");

            return self::FAILURE;
        }

        $out = $this->option('out') ?: dirname($file).DIRECTORY_SEPARATOR.'listaanimes-correspondencias.json';
        if (is_file($out) && ! $this->option('force')) {
            $this->error("A saída já existe e pode ter escolhas feitas à mão: {$out}. Use --force para sobrescrever.");

            return self::FAILURE;
        }

        $result = $matcher->match($import);
        file_put_contents($out, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        $this->report($result);
        $this->info("Correspondências salvas em {$out}");

        return self::SUCCESS;
    }

    /**
     * @param  array<mixed>  $import
     */
    private function valid(array $import): bool
    {
        if (! is_array($import['entries'] ?? null) || $import['entries'] === []) {
            return false;
        }
        foreach ($import['entries'] as $entry) {
            if (! is_array($entry) || ! is_int($entry['ordem'] ?? null) || ! is_string($entry['nome'] ?? null)
                || ! is_array($entry['extra_entries'] ?? [])) {
                return false;
            }
            foreach ($entry['extra_entries'] ?? [] as $extra) {
                if (! is_array($extra) || ! is_string($extra['nome'] ?? null)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array{entries: list<array<string, mixed>>, same_franchise: list<array{franchise_id: int, ordens: list<int>}>}  $result
     */
    private function report(array $result): void
    {
        $items = collect($result['entries'])->flatMap(fn (array $entry): array => array_map(
            fn (array $item): array => $item + ['ordem' => $entry['ordem']],
            [$entry, ...$entry['extra_entries']],
        ));

        $this->line(sprintf(
            'Pelo id do MAL: %d · por nome idêntico: %d · para escolher: %d',
            $items->where('method', 'mal_id')->count(),
            $items->where('method', 'name_exact')->count(),
            $items->whereNull('anime_id')->count(),
        ));

        $pending = $items->whereNull('anime_id')->map(function (array $item): array {
            $best = $item['candidates'][0] ?? null;

            return [$item['ordem'], $item['nome'], $best ? "{$best['title']} (#{$best['anime_id']}, {$best['similarity']})" : '—'];
        });
        if ($pending->isNotEmpty()) {
            $this->table(['Ordem', 'Nome', 'Melhor candidato'], $pending->values()->all());
        }
        foreach ($result['same_franchise'] as $group) {
            $this->warn("Mesma franquia {$group['franchise_id']}: ordens ".implode(', ', $group['ordens']));
        }
    }
}
