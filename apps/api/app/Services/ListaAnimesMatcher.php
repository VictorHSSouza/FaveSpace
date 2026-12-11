<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Liga as entradas do arquivo de importação do ListaAnimes aos animes do catálogo local, sem
 * gravar nada: pelo id do MyAnimeList quando há um, e por nome nos demais. Só um título idêntico
 * (sem acentos, caixa e pontuação) é escolhido sozinho; os outros recebem candidatos para o dono
 * escolher.
 */
class ListaAnimesMatcher
{
    public const CANDIDATE_LIMIT = 3;

    private const ROWS_PER_TERM = 300;

    private const TITLE_COLUMNS = ['title', 'title_english', 'title_japanese'];

    /** @var list<string> */
    private const STOPWORDS = ['the', 'of', 'in', 'a', 'an', 'and', 'to', 'with', 'my', 'is', 'i', 'on', 'for', 'o', 'os', 'as', 'e', 'de', 'do', 'da', 'dos', 'das', 'no', 'na', 'um', 'uma', 'em', 'com', 'para', 'wa', 'ga', 'ni'];

    /**
     * @param  array{entries: list<array<string, mixed>>}  $import
     * @return array{entries: list<array<string, mixed>>, same_franchise: list<array{franchise_id: int, ordens: list<int>}>}
     */
    public function match(array $import): array
    {
        $entries = [];
        foreach ($import['entries'] as $entry) {
            $extras = [];
            foreach ($entry['extra_entries'] ?? [] as $index => $extra) {
                $extras[] = ['index' => $index] + $this->matchOne($extra['nome'], $extra['mal_id'] ?? null);
            }
            $entries[] = ['ordem' => $entry['ordem'], 'listaanimes_id' => $entry['listaanimes_id'] ?? null]
                + $this->matchOne($entry['nome'], $entry['mal_id'] ?? null)
                + ['extra_entries' => $extras];
        }

        return ['entries' => $entries, 'same_franchise' => $this->sameFranchise($entries)];
    }

    /**
     * @return array{nome: string, mal_id: ?int, method: ?string, anime_id: ?int, source: ?string, external_id: ?int, franchise_id: ?int, title: ?string, candidates: list<array<string, mixed>>}
     */
    private function matchOne(string $name, mixed $malId): array
    {
        $result = ['nome' => trim($name), 'mal_id' => $malId === null ? null : (int) $malId, 'method' => null, 'anime_id' => null, 'source' => null, 'external_id' => null, 'franchise_id' => null, 'title' => null, 'candidates' => []];

        if ($malId !== null) {
            $anime = $this->animes()->where('mal_id', (int) $malId)->orderByDesc('popularity')->orderBy('id')->first();
            if ($anime) {
                return $this->choose($result, $anime, 'mal_id');
            }
        }

        $candidates = $this->candidates($name);
        $result['candidates'] = $candidates->map(fn (array $candidate): array => [
            'anime_id' => $candidate['anime']->id,
            'source' => $candidate['anime']->source,
            'external_id' => $candidate['anime']->external_id,
            'franchise_id' => $candidate['anime']->franchise_id,
            'title' => $candidate['anime']->title,
            'title_english' => $candidate['anime']->title_english,
            'type' => $candidate['anime']->type,
            'season_year' => $candidate['anime']->season_year,
            'similarity' => $candidate['similarity'],
        ])->all();

        $exact = $candidates->filter(fn (array $candidate): bool => $candidate['similarity'] === 1.0);
        if ($exact->count() === 1) {
            return $this->choose($result, $exact->first()['anime'], 'name_exact');
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function choose(array $result, Anime $anime, string $method): array
    {
        return array_merge($result, ['method' => $method, 'anime_id' => $anime->id, 'source' => $anime->source, 'external_id' => $anime->external_id, 'franchise_id' => $anime->franchise_id, 'title' => $anime->title]);
    }

    /**
     * @return Collection<int, array{anime: Anime, similarity: float}>
     */
    private function candidates(string $name): Collection
    {
        $wanted = $this->tokens($name);
        $terms = collect($wanted)->reject(fn (string $token): bool => strlen($token) < 3)
            ->unique()->sortByDesc(fn (string $token): int => strlen($token))->take(3);

        $rows = collect();
        foreach ($terms as $term) {
            $rows = $rows->merge($this->animes()->where(function (Builder $query) use ($term): void {
                foreach (self::TITLE_COLUMNS as $column) {
                    $query->orWhereRaw("lower({$column}) like ?", ['%'.$term.'%']);
                }
            })->orderByDesc('popularity')->orderBy('id')->limit(self::ROWS_PER_TERM)->get());
        }

        return $rows->unique('id')
            ->map(fn (Anime $anime): array => ['anime' => $anime, 'similarity' => $this->similarity($name, $wanted, $anime)])
            ->filter(fn (array $candidate): bool => $candidate['similarity'] > 0)
            ->sort(fn (array $a, array $b): int => [$b['similarity'], $b['anime']->popularity ?? 0, $a['anime']->id]
                <=> [$a['similarity'], $a['anime']->popularity ?? 0, $b['anime']->id])
            ->take(self::CANDIDATE_LIMIT)
            ->values();
    }

    /**
     * Maior coincidência entre o nome e um dos títulos: 1 para título idêntico; senão, a
     * proporção de palavras em comum (coeficiente de Dice), com três casas e abaixo de 1.
     *
     * @param  list<string>  $wanted
     */
    private function similarity(string $name, array $wanted, Anime $anime): float
    {
        $wanted = array_unique($wanted);
        $best = 0.0;
        foreach (self::TITLE_COLUMNS as $column) {
            if (! $anime->{$column} || ! $this->isLatin($anime->{$column})) {
                continue;
            }
            if ($this->normalize($anime->{$column}) === $this->normalize($name)) {
                return 1.0;
            }
            $title = array_unique($this->tokens($anime->{$column}));
            if ($wanted === [] || $title === []) {
                continue;
            }
            $best = max($best, 2 * count(array_intersect($wanted, $title)) / (count($wanted) + count($title)));
        }

        return round(min($best, 0.999), 3);
    }

    /**
     * @return list<string>
     */
    private function tokens(string $text): array
    {
        return array_values(array_filter(
            explode(' ', $this->normalize($text)),
            fn (string $token): bool => $token !== '' && ! in_array($token, self::STOPWORDS, true),
        ));
    }

    /**
     * Títulos em outra escrita (o japonês original) perdem quase tudo ao virar ASCII e
     * poderiam parecer idênticos a um nome curto; por isso ficam fora da comparação.
     */
    private function isLatin(string $text): bool
    {
        return preg_match('/[^\p{Latin}\p{Common}\p{Inherited}]/u', $text) === 0;
    }

    private function normalize(string $text): string
    {
        $text = Str::lower(Str::ascii($text));

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9]+/', ' ', $text)));
    }

    /**
     * @return Builder<Anime>
     */
    private function animes(): Builder
    {
        return Anime::query()->without('approvedDescriptions')
            ->select(['id', 'source', 'external_id', 'franchise_id', 'mal_id', 'title', 'title_english', 'title_japanese', 'type', 'season_year', 'popularity']);
    }

    /**
     * Franquias escolhidas por mais de uma entrada (as extras da própria entrada não contam).
     *
     * @param  list<array<string, mixed>>  $entries
     * @return list<array{franchise_id: int, ordens: list<int>}>
     */
    private function sameFranchise(array $entries): array
    {
        $byFranchise = [];
        foreach ($entries as $entry) {
            $franchises = collect([$entry['franchise_id']])->merge(array_column($entry['extra_entries'], 'franchise_id'))->filter()->unique();
            foreach ($franchises as $franchiseId) {
                $byFranchise[$franchiseId][] = $entry['ordem'];
            }
        }

        $groups = [];
        foreach ($byFranchise as $franchiseId => $ordens) {
            if (count($ordens) > 1) {
                $groups[] = ['franchise_id' => (int) $franchiseId, 'ordens' => $ordens];
            }
        }

        return $groups;
    }
}
