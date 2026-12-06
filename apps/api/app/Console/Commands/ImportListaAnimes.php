<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ListaAnimesImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Segunda etapa da importação do ListaAnimes: grava a biblioteca de uma pessoa a partir do
 * arquivo normalizado e das correspondências revisadas. Com --dry-run, faz tudo numa transação
 * desfeita no fim, para mostrar o resultado sem gravar.
 */
class ImportListaAnimes extends Command
{
    protected $signature = 'listaanimes:import
        {user : Id da pessoa dona da biblioteca}
        {file : Arquivo normalizado da importação (listaanimes-importacao.json)}
        {matches : Correspondências revisadas (listaanimes-correspondencias.json)}
        {--dry-run : Mostra o resultado sem gravar}';

    protected $description = 'Importa o ListaAnimes para a biblioteca de uma pessoa, com as datas originais';

    public function handle(ListaAnimesImporter $importer): int
    {
        $user = User::query()->find($this->argument('user'));
        if (! $user) {
            $this->error('Pessoa não encontrada.');

            return self::FAILURE;
        }
        $import = $this->json((string) $this->argument('file'));
        $matches = $this->json((string) $this->argument('matches'));
        if ($import === null || $matches === null) {
            $this->error('Arquivo ausente ou inválido.');

            return self::FAILURE;
        }

        try {
            $prepared = $importer->prepare($import, $matches);
        } catch (InvalidArgumentException $e) {
            $this->error('Nada foi gravado. Problemas encontrados:');
            $this->line($e->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            DB::beginTransaction();
        }
        try {
            $result = $importer->import($user, $prepared);
        } finally {
            if ($dryRun) {
                DB::rollBack();
            }
        }

        $this->report($result, $dryRun);

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function json(string $path): ?array
    {
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * @param  array{created: list<array<string, mixed>>, skipped: list<array<string, mixed>>}  $result
     */
    private function report(array $result, bool $dryRun): void
    {
        $this->info(($dryRun ? 'Simulação, nada gravado. ' : '').sprintf('Criadas: %d · puladas: %d', count($result['created']), count($result['skipped'])));
        foreach ($result['skipped'] as $entry) {
            $this->warn("Pulada #{$entry['ordem']} {$entry['nome']}: {$entry['reason']}");
        }

        $order = collect($result['created'])->filter(fn (array $entry): bool => $entry['completed_at'] !== null)
            ->sortBy(fn (array $entry): array => [$entry['completed_at']->getTimestamp(), $entry['ordem']])->values();
        $rows = $order->map(fn (array $entry, int $index): array => [
            '#'.($index + 1), $entry['ordem'], $entry['nome'], $entry['completed_at']->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            $index > 0 && $entry['ordem'] < $order[$index - 1]['ordem'] ? 'mudou' : '',
        ]);
        if ($rows->isNotEmpty()) {
            $this->table(['Ordem assistida', 'Ordem no ListaAnimes', 'Nome', 'Concluído em', ''], $rows->all());
        }
    }
}
