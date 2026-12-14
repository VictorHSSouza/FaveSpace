<?php

namespace App\Services\Catalog;

use App\Models\CatalogMatch;
use App\Services\TmdbClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pareia os animes da fonte atual com uma fonte nova. MyAnimeList: pelo `mal_id` que o AniList já
 * deu. TMDB: pelos IDs que o Wikidata liga; a temporada sai da data de estreia, e temporadas sem
 * ligação própria aproveitam a série de outro anime da mesma franquia. Pares manuais não mudam.
 */
class CatalogMatcher
{
    /** Distância máxima entre a estreia no catálogo e a da temporada no TMDB. */
    private const MAX_DAYS_APART = 60;

    private const SEASON_TYPES = ['TV', 'TV_SHORT', 'ONA'];

    public function __construct(private WikidataClient $wikidata, private TmdbClient $tmdb) {}

    /**
     * @param  callable(string): void  $progress
     * @return array<string, int> Quantos ficaram por método.
     */
    public function match(string $target, string $fromSource, bool $onlyLibraries, callable $progress): array
    {
        $animes = DB::table('animes')->where('source', $fromSource)
            ->when($onlyLibraries, fn ($query) => $query->whereIn('id', $this->libraryAnimeIds($fromSource)))
            ->get(['id', 'external_id', 'mal_id', 'type', 'start_date', 'franchise_id', 'popularity', 'title', 'title_english']);
        $progress("Pareando {$animes->count()} animes com {$target}...");
        $manual = CatalogMatch::where('target', $target)->where('method', 'manual')->pluck('anime_id')->flip();
        $found = $target === 'mal' ? $this->matchMal($animes) : $this->matchTmdb($animes, $fromSource, $progress);

        // Dois animes no mesmo item: fica com o mais popular; os pares manuais mandam.
        $owners = CatalogMatch::where('target', $target)->where('method', 'manual')->whereNotNull('external_id')->pluck('anime_id', 'external_id')->all();
        $byPopularity = $animes->sortByDesc(fn ($anime) => (int) $anime->popularity)->pluck('id');
        $rows = [];
        foreach ($byPopularity as $animeId) {
            if (isset($manual[$animeId])) {
                continue;
            }
            [$externalId, $method, $note] = $found[$animeId] ?? [null, 'none', null];
            if ($externalId !== null && isset($owners[$externalId]) && $owners[$externalId] !== $animeId) {
                [$externalId, $method, $note] = [null, 'duplicate', 'Mesmo item do anime #'.$owners[$externalId]];
            } elseif ($externalId !== null) {
                $owners[$externalId] = $animeId;
            }
            $rows[] = ['anime_id' => $animeId, 'target' => $target, 'external_id' => $externalId, 'method' => $method, 'note' => $note, 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            CatalogMatch::upsert($chunk, ['anime_id', 'target'], ['external_id', 'method', 'note', 'updated_at']);
        }

        return array_count_values(array_column($rows, 'method')) + ['manual' => $manual->count()];
    }

    /**
     * Animes ligados a alguma biblioteca: a temporada salva ou a franquia salva.
     *
     * @return list<int>
     */
    public function libraryAnimeIds(string $source): array
    {
        return DB::table('animes')->where('source', $source)->where(function ($query) {
            $query->whereIn('id', DB::table('anime_lists')->select('anime_id'))
                ->orWhereIn('franchise_id', DB::table('franchise_lists')->select('franchise_id'));
        })->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<int, array{0: ?int, 1: string, 2: ?string}> */
    private function matchMal(iterable $animes): array
    {
        $found = [];
        foreach ($animes as $anime) {
            if ($anime->mal_id) {
                $found[(int) $anime->id] = [(int) $anime->mal_id, 'mal_id', null];
            }
        }

        return $found;
    }

    /**
     * @param  callable(string): void  $progress
     * @return array<int, array{0: ?int, 1: string, 2: ?string}>
     */
    private function matchTmdb($animes, string $fromSource, callable $progress): array
    {
        $progress('Lendo as ligações do Wikidata...');
        $byAnilist = $byMal = [];
        foreach ($this->wikidata->tmdbLinks() as $link) {
            if ($link['anilist'] !== null) {
                $byAnilist[$link['anilist']] = $link;
            }
            if ($link['mal'] !== null) {
                $byMal[$link['mal']] = $link;
            }
        }

        $found = [];
        $showsByFranchise = [];
        $pending = [];
        foreach ($animes as $anime) {
            $link = ($fromSource === 'anilist' ? ($byAnilist[(int) $anime->external_id] ?? null) : null) ?? ($anime->mal_id ? ($byMal[(int) $anime->mal_id] ?? null) : null);
            if ($link !== null && $link['tmdb_movie'] !== null && ($anime->type === 'MOVIE' || $link['tmdb_tv'] === null)) {
                $found[(int) $anime->id] = [TmdbId::movie($link['tmdb_movie']), 'wikidata', null];

                continue;
            }
            if ($link !== null && $link['tmdb_tv'] !== null) {
                $showsByFranchise[(int) $anime->franchise_id][$link['tmdb_tv']] = true;
                $pending[] = [$anime, $link['tmdb_tv'], 'wikidata'];

                continue;
            }
            $pending[] = [$anime, null, 'wikidata_franchise'];
        }

        $shows = [];
        $seasonOf = function (object $anime, int $tvId) use (&$shows): ?int {
            $shows[$tvId] ??= $this->tmdb->show($tvId) ?? ['seasons' => []];

            return self::closestSeason($shows[$tvId]['seasons'] ?? [], $anime->start_date, $anime->type);
        };
        $progress('Escolhendo as temporadas pelas datas de estreia...');
        foreach ($pending as [$anime, $tvId, $method]) {
            $candidates = $tvId !== null ? [$tvId] : array_keys($showsByFranchise[(int) $anime->franchise_id] ?? []);
            if ($tvId === null && ! in_array($anime->type, self::SEASON_TYPES, true)) {
                continue;
            }
            foreach ($candidates as $candidate) {
                $season = $seasonOf($anime, $candidate);
                if ($season !== null) {
                    $found[(int) $anime->id] = [TmdbId::season($candidate, $season), $method, null];

                    break;
                }
            }
            if (! isset($found[(int) $anime->id]) && $tvId !== null) {
                $found[(int) $anime->id] = [null, 'none', "Série TMDB {$tvId} sem temporada na mesma data"];
            }
        }

        // Sem ligação no Wikidata: busca pelo título, aceita só animação japonesa com a mesma data de
        // estreia (até 60 dias) e marca para revisão. Depois, as outras temporadas da franquia usam a série achada.
        $progress('Buscando pelo título o que o Wikidata não liga...');
        $left = collect($pending)->map(fn ($item) => $item[0])->filter(fn ($anime) => ! isset($found[(int) $anime->id]) && $anime->start_date !== null)
            ->sortBy('start_date');
        foreach ($left as $anime) {
            if (in_array($anime->type, self::SEASON_TYPES, true)) {
                foreach ($showsByFranchise[(int) $anime->franchise_id] ?? [] as $tvId => $true) {
                    if (($season = $seasonOf($anime, $tvId)) !== null) {
                        $found[(int) $anime->id] = [TmdbId::season($tvId, $season), 'search_franchise', 'Conferir'];

                        continue 2;
                    }
                }
                foreach ($this->candidates('tv', $anime) as $result) {
                    if (($season = $seasonOf($anime, (int) $result['id'])) !== null) {
                        $found[(int) $anime->id] = [TmdbId::season((int) $result['id'], $season), 'search', 'Conferir: achado pelo título'];
                        $showsByFranchise[(int) $anime->franchise_id][(int) $result['id']] = true;

                        continue 2;
                    }
                }
            } elseif ($anime->type === 'MOVIE') {
                foreach ($this->candidates('movie', $anime) as $result) {
                    if (! empty($result['release_date']) && abs(Carbon::parse($result['release_date'])->diffInDays(Carbon::parse($anime->start_date))) <= self::MAX_DAYS_APART) {
                        $found[(int) $anime->id] = [TmdbId::movie((int) $result['id']), 'search', 'Conferir: achado pelo título'];

                        continue 2;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Animação japonesa achada pelo título em inglês e pelo romaji, sem repetir.
     *
     * @param  'tv'|'movie'  $kind
     * @return list<array<string, mixed>>
     */
    private function candidates(string $kind, object $anime): array
    {
        $results = [];
        foreach (array_unique(array_filter([$anime->title_english, $anime->title])) as $title) {
            foreach (array_slice($this->tmdb->searchResults($kind, (string) $title), 0, 5) as $result) {
                if (($result['original_language'] ?? null) === 'ja' && in_array(16, $result['genre_ids'] ?? [], true)) {
                    $results[(int) $result['id']] = $result;
                }
            }
            if ($results !== []) {
                break;
            }
        }

        return array_values($results);
    }

    /**
     * Temporada (≥ 1) com estreia mais perto da do anime, até {@see MAX_DAYS_APART} dias. Sem data,
     * só vale quando a série tem uma temporada.
     *
     * @param  list<array<string, mixed>>  $seasons
     */
    public static function closestSeason(array $seasons, ?string $startDate, ?string $type): ?int
    {
        if (! in_array($type, self::SEASON_TYPES, true) && $type !== null) {
            return null;
        }
        $regular = array_values(array_filter($seasons, fn (array $season) => (int) ($season['season_number'] ?? 0) > 0));
        if ($startDate === null) {
            return count($regular) === 1 ? (int) $regular[0]['season_number'] : null;
        }
        $best = null;
        $bestDays = self::MAX_DAYS_APART + 1;
        foreach ($regular as $season) {
            if (empty($season['air_date'])) {
                continue;
            }
            $days = abs(Carbon::parse($season['air_date'])->diffInDays(Carbon::parse($startDate)));
            if ($days < $bestDays) {
                [$best, $bestDays] = [(int) $season['season_number'], $days];
            }
        }

        return $best;
    }
}
