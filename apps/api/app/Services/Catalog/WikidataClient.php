<?php

namespace App\Services\Catalog;

/**
 * Consultas ao Wikidata (dados CC0, sem crédito obrigatório). Serve para ligar os IDs do AniList
 * e do MyAnimeList aos do TMDB e para achar os filmes de uma série.
 */
class WikidataClient
{
    public function __construct(private ProviderHttp $http) {}

    /**
     * IDs do TMDB conhecidos por ID do AniList e do MyAnimeList, numa consulta só.
     *
     * @return list<array{anilist: ?int, mal: ?int, tmdb_tv: ?int, tmdb_movie: ?int}>
     */
    public function tmdbLinks(): array
    {
        $rows = $this->select(<<<'SPARQL'
            SELECT ?anilist ?mal ?tv ?movie WHERE {
              { ?item wdt:P8729 ?anilist } UNION { ?item wdt:P4086 ?mal }
              OPTIONAL { ?item wdt:P8729 ?anilist }
              OPTIONAL { ?item wdt:P4086 ?mal }
              OPTIONAL { ?item wdt:P4983 ?tv }
              OPTIONAL { ?item wdt:P4947 ?movie }
              FILTER(BOUND(?tv) || BOUND(?movie))
            }
            SPARQL);

        return array_map(fn (array $row) => [
            'anilist' => self::int($row['anilist'] ?? null),
            'mal' => self::int($row['mal'] ?? null),
            'tmdb_tv' => self::int($row['tv'] ?? null),
            'tmdb_movie' => self::int($row['movie'] ?? null),
        ], $rows);
    }

    /**
     * Filmes do TMDB que o Wikidata põe como parte de uma série do TMDB.
     *
     * @return list<int>
     */
    public function moviesOfSeries(int $tvId): array
    {
        $rows = $this->select(sprintf(<<<'SPARQL'
            SELECT DISTINCT ?movie WHERE {
              ?series wdt:P4983 "%d" .
              ?film wdt:P4947 ?movie ; (wdt:P179|wdt:P361) ?series .
            }
            SPARQL, $tvId));

        return array_values(array_filter(array_map(fn (array $row) => self::int($row['movie'] ?? null), $rows)));
    }

    /**
     * Série do TMDB de que um filme faz parte, segundo o Wikidata.
     */
    public function seriesOfMovie(int $movieId): ?int
    {
        $rows = $this->select(sprintf(<<<'SPARQL'
            SELECT ?tv WHERE {
              ?film wdt:P4947 "%d" ; (wdt:P179|wdt:P361) ?series .
              ?series wdt:P4983 ?tv .
            } LIMIT 1
            SPARQL, $movieId));

        return self::int($rows[0]['tv'] ?? null);
    }

    /**
     * Séries do TMDB que vêm antes e depois desta, segundo o Wikidata ("segue" e "seguido por"),
     * como Naruto e Naruto Shippuden, que o TMDB guarda separadas.
     *
     * @return array{follows: ?int, followed_by: ?int}
     */
    public function seriesSequence(int $tvId): array
    {
        $rows = $this->select(sprintf(<<<'SPARQL'
            SELECT ?before ?after WHERE {
              ?series wdt:P4983 "%d" .
              OPTIONAL { ?series wdt:P155 ?prev . ?prev wdt:P4983 ?before . }
              OPTIONAL { ?series wdt:P156 ?next . ?next wdt:P4983 ?after . }
            } LIMIT 1
            SPARQL, $tvId));

        return ['follows' => self::int($rows[0]['before'] ?? null), 'followed_by' => self::int($rows[0]['after'] ?? null)];
    }

    /** @return list<array<string, string>> */
    private function select(string $sparql): array
    {
        $data = $this->http->get('wikidata', (string) config('services.wikidata.sparql_url'), ['query' => $sparql, 'format' => 'json'], [
            'User-Agent' => (string) config('services.wikidata.user_agent'),
            'Accept' => 'application/sparql-results+json',
        ]);

        return array_map(
            fn (array $binding) => array_map(fn (array $value) => (string) ($value['value'] ?? ''), $binding),
            $data['results']['bindings'] ?? [],
        );
    }

    private static function int(?string $value): ?int
    {
        return $value !== null && ctype_digit($value) ? (int) $value : null;
    }
}
