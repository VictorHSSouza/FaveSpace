<?php

namespace App\Console\Commands;

use App\Models\Anime;
use App\Models\CatalogMatch;
use App\Services\Catalog\CatalogMatcher;
use App\Services\Catalog\ProviderHttp;
use App\Services\Catalog\TmdbId;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pareia o catálogo atual com uma fonte nova, relata a cobertura e leva o pareamento manual por CSV:
 * `--export` grava os animes de bibliotecas ainda sem par; `--import` lê a coluna `target_id`
 * preenchida (número, `movie:ID` ou `tv:SÉRIE:TEMPORADA` no TMDB).
 */
class MatchCatalog extends Command
{
    protected $signature = 'catalog:match {target : mal ou tmdb}
        {--only-libraries : Só os animes ligados a alguma biblioteca}
        {--export= : Grava um CSV com os animes de bibliotecas sem par}
        {--import= : Lê pares manuais de um CSV}
        {--report : Só mostra a cobertura atual}';

    protected $description = 'Pareia o catálogo atual com o MyAnimeList ou o TMDB';

    public function handle(CatalogMatcher $matcher): int
    {
        $target = (string) $this->argument('target');
        ProviderHttp::$waitForBudget = true;
        $from = (string) config('services.anime.provider');
        if (! in_array($target, CatalogMatch::TARGETS, true) || $target === $from) {
            $this->error('Fonte inválida: use mal ou tmdb, diferente da fonte em uso.');

            return self::INVALID;
        }

        if ($path = $this->option('import')) {
            return $this->import($target, (string) $path);
        }
        if (! $this->option('report') && ! $this->option('export')) {
            $counts = $matcher->match($target, $from, (bool) $this->option('only-libraries'), fn (string $line) => $this->line($line));
            $this->table(['Método', 'Animes'], collect($counts)->map(fn ($count, $method) => [$method, $count])->values()->all());
        }
        $this->report($matcher, $target, $from);
        if ($path = $this->option('export')) {
            $this->export($matcher, $target, $from, (string) $path);
        }

        return self::SUCCESS;
    }

    private function report(CatalogMatcher $matcher, string $target, string $from): void
    {
        $library = $matcher->libraryAnimeIds($from);
        $matched = fn ($ids = null) => CatalogMatch::where('target', $target)->whereNotNull('external_id')
            ->when($ids !== null, fn ($query) => $query->whereIn('anime_id', $ids))->count();
        $total = Anime::where('source', $from)->count();
        $franchises = DB::table('franchise_lists as fl')->join('franchises as f', 'f.id', '=', 'fl.franchise_id')
            ->where('f.source', $from)->distinct()->count('fl.franchise_id');
        $franchisesMatched = DB::table('franchise_lists as fl')->join('franchises as f', 'f.id', '=', 'fl.franchise_id')
            ->where('f.source', $from)
            ->whereExists(fn ($query) => $query->from('animes as a')->join('catalog_matches as m', 'm.anime_id', '=', 'a.id')
                ->whereColumn('a.franchise_id', 'f.id')->where('m.target', $target)->whereNotNull('m.external_id'))
            ->distinct()->count('fl.franchise_id');

        $this->table(['Cobertura em '.$target, 'Com par', 'Total'], [
            ['Franquias em bibliotecas (alguma temporada com par)', $franchisesMatched, $franchises],
            ['Animes ligados a bibliotecas', $matched($library), count($library)],
            ['Catálogo inteiro', $matched(), $total],
        ]);
    }

    private function export(CatalogMatcher $matcher, string $target, string $from, string $path): void
    {
        $rows = DB::table('animes as a')->leftJoin('catalog_matches as m', fn ($join) => $join->on('m.anime_id', '=', 'a.id')->where('m.target', $target))
            ->whereIn('a.id', $matcher->libraryAnimeIds($from))->whereNull('m.external_id')
            ->orderBy('a.franchise_id')->orderBy('a.start_date')
            ->get(['a.id', 'a.title', 'a.title_english', 'a.type', 'a.start_date', 'a.mal_id', 'a.external_id', 'm.method', 'm.note']);
        $handle = fopen($path, 'w');
        fputcsv($handle, ['anime_id', 'title', 'title_english', 'type', 'start_date', 'mal_id', 'current_external_id', 'method', 'note', 'target_id'], escape: '');
        foreach ($rows as $row) {
            fputcsv($handle, [$row->id, $row->title, $row->title_english, $row->type, $row->start_date, $row->mal_id, $row->external_id, $row->method, $row->note, ''], escape: '');
        }
        fclose($handle);
        $this->info("{$rows->count()} animes sem par gravados em {$path}.");
    }

    private function import(string $target, string $path): int
    {
        if (! is_readable($path)) {
            $this->error("Não consegui ler {$path}.");

            return self::FAILURE;
        }
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '') ?: [];
        $saved = $invalid = 0;
        while (($line = fgetcsv($handle, escape: '')) !== false) {
            $row = array_combine($header, array_pad($line, count($header), ''));
            $animeId = (int) ($row['anime_id'] ?? 0);
            $raw = trim((string) ($row['target_id'] ?? ''));
            if ($raw === '' || ! Anime::whereKey($animeId)->exists()) {
                continue;
            }
            $externalId = self::parseTargetId($target, $raw);
            if ($externalId === null) {
                $this->warn("Linha do anime {$animeId}: \"{$raw}\" não é um ID válido.");
                $invalid++;

                continue;
            }
            CatalogMatch::updateOrCreate(['anime_id' => $animeId, 'target' => $target], ['external_id' => $externalId, 'method' => 'manual', 'note' => null]);
            $saved++;
        }
        fclose($handle);
        $this->info("Pares manuais gravados: {$saved}. Inválidos: {$invalid}.");

        return $invalid > 0 ? self::FAILURE : self::SUCCESS;
    }

    public static function parseTargetId(string $target, string $raw): ?int
    {
        if ($target === 'mal') {
            return ctype_digit($raw) ? (int) $raw : null;
        }

        return match (true) {
            (bool) preg_match('/^movie:(\d+)$/', $raw, $parts) => TmdbId::movie((int) $parts[1]),
            (bool) preg_match('/^tv:(\d+):(\d{1,2})$/', $raw, $parts) => TmdbId::season((int) $parts[1], (int) $parts[2]),
            ctype_digit($raw) && in_array((int) $raw % 10, [1, 2], true) => (int) $raw,
            default => null,
        };
    }
}
