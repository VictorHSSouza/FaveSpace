<?php

namespace App\Console\Commands;

use App\Exceptions\AnimeProviderException;
use App\Models\CatalogMatch;
use App\Models\CatalogStaging;
use App\Services\Catalog\CatalogMatcher;
use App\Services\Catalog\ProviderHttp;
use App\Services\MyAnimeListClient;
use App\Services\TmdbClient;
use Illuminate\Console\Command;

/**
 * Baixa, aos poucos, os dados da fonte nova para os animes pareados e os guarda na área de preparo.
 * Retoma de onde parou; bibliotecas primeiro.
 */
class FetchCatalog extends Command
{
    protected $signature = 'catalog:fetch {target : mal ou tmdb} {--limit=200 : Itens por execução} {--refetch : Baixa de novo o que já está guardado}';

    protected $description = 'Baixa os dados da fonte nova para os animes pareados';

    public function handle(CatalogMatcher $matcher): int
    {
        $target = (string) $this->argument('target');
        ProviderHttp::$waitForBudget = true;
        if (! in_array($target, CatalogMatch::TARGETS, true)) {
            $this->error('Fonte inválida: use mal ou tmdb.');

            return self::INVALID;
        }
        $provider = $target === 'mal' ? app(MyAnimeListClient::class) : app(TmdbClient::class);
        $library = array_flip($matcher->libraryAnimeIds((string) config('services.anime.provider')));
        $queue = CatalogMatch::where('target', $target)->whereNotNull('external_id')
            ->when(! $this->option('refetch'), fn ($query) => $query->whereNotExists(fn ($exists) => $exists->from('catalog_staging as s')
                ->whereColumn('s.external_id', 'catalog_matches.external_id')->where('s.target', $target)))
            ->get(['anime_id', 'external_id'])
            ->sortBy(fn ($match) => isset($library[$match->anime_id]) ? 0 : 1)
            ->unique('external_id')->take(max(1, (int) $this->option('limit')));

        $saved = 0;
        foreach ($queue as $match) {
            try {
                $anime = $provider->getAnimeById($match->external_id);
                $relations = $anime === null ? [] : $provider->getAnimeRelations($match->external_id);
            } catch (AnimeProviderException $exception) {
                $this->warn("Pausado: {$exception->getMessage()}");

                break;
            }
            if ($anime === null) {
                CatalogMatch::where('target', $target)->where('external_id', $match->external_id)
                    ->update(['external_id' => null, 'method' => 'none', 'note' => "Item {$match->external_id} não existe na fonte"]);

                continue;
            }
            CatalogStaging::updateOrCreate(['target' => $target, 'external_id' => $match->external_id], ['anime' => $anime->toArray(), 'relations' => $relations]);
            $saved++;
        }
        $left = CatalogMatch::where('target', $target)->whereNotNull('external_id')
            ->whereNotExists(fn ($exists) => $exists->from('catalog_staging as s')->whereColumn('s.external_id', 'catalog_matches.external_id')->where('s.target', $target))
            ->distinct()->count('external_id');
        $this->info("Baixados agora: {$saved}. Faltam: {$left}.");

        return self::SUCCESS;
    }
}
