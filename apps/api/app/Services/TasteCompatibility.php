<?php

namespace App\Services;

use App\Models\FranchiseList;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Quão parecido é o gosto de duas pessoas, pelas notas dos animes que as duas avaliaram.
 * Só entram as entradas da outra pessoa que o leitor pode ver.
 */
class TasteCompatibility
{
    /** Abaixo disso, a porcentagem diria mais sobre o acaso do que sobre o gosto. */
    public const MINIMUM_COMMON = 3;

    /** A partir daqui a porcentagem vale inteira; antes, fica puxada para 50%. */
    private const FULL_CONFIDENCE = 10;

    /**
     * @return array{percent: int|null, common_count: int, agreements: list<array<string, mixed>>, disagreement: array<string, mixed>|null}
     */
    public function between(User $viewer, User $other): array
    {
        return $this->compare($this->scores($viewer, $viewer), $this->scores($viewer, $other));
    }

    /**
     * Para cartões de pessoas: compatibilidade resumida e até três capas das entradas mais bem
     * avaliadas que o leitor pode ver. Perfil que ele não pode ver fica sem nada.
     *
     * @param  list<int>  $userIds
     * @return array<int, array{compatibility: array{percent: int|null, common_count: int}, favorites: list<array{id: int, title: string, title_english: string|null, image: string|null}>}>
     */
    public function cards(User $viewer, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $mine = $this->scores($viewer, $viewer);
        $lists = $this->visibleLists($viewer)->whereIn('franchise_lists.user_id', $userIds)->get()->groupBy('user_id');
        $cards = [];
        foreach ($userIds as $id) {
            $theirs = $this->mapScores($lists->get($id, collect()));
            $result = $this->compare($mine, $theirs);
            $cards[$id] = [
                'compatibility' => ['percent' => $result['percent'], 'common_count' => $result['common_count']],
                'favorites' => $theirs->sortByDesc('score')->take(3)->pluck('franchise')->values()->all(),
            ];
        }

        return $cards;
    }

    /**
     * Só a porcentagem, para muitas pessoas de uma vez (ranking do feed): lê apenas nota e
     * franquia, e só das franquias que o leitor avaliou.
     *
     * @param  list<int>  $userIds
     * @return array<int, int|null>
     */
    public function percents(User $viewer, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $plain = fn (Collection $lists) => $lists->map(fn (FranchiseList $list) => ['id' => $list->franchise_id, 'score' => $list->effectiveScore()])
            ->filter(fn (array $entry) => $entry['score'] !== null)
            ->mapWithKeys(fn (array $entry) => [$entry['id'] => ['score' => (float) $entry['score'], 'franchise' => ['id' => $entry['id']]]]);
        $columns = ['franchise_lists.id', 'franchise_lists.user_id', 'franchise_lists.franchise_id', 'franchise_lists.score'];
        $mine = $plain(FranchiseList::visibleTo($viewer)->where('franchise_lists.user_id', $viewer->id)->withAvg('seasons', 'score')->get($columns));
        $lists = FranchiseList::visibleTo($viewer)->whereIn('franchise_lists.user_id', $userIds)
            ->whereIn('franchise_lists.franchise_id', $mine->keys())->withAvg('seasons', 'score')->get($columns)->groupBy('user_id');

        return collect($userIds)->mapWithKeys(fn (int $id) => [$id => $this->compare($mine, $plain($lists->get($id, collect())))['percent']])->all();
    }

    /**
     * @param  Collection<int, array{score: float, franchise: array<string, mixed>}>  $mine
     * @param  Collection<int, array{score: float, franchise: array<string, mixed>}>  $theirs
     * @return array{percent: int|null, common_count: int, agreements: list<array<string, mixed>>, disagreement: array<string, mixed>|null}
     */
    private function compare(Collection $mine, Collection $theirs): array
    {
        $common = $mine->intersectByKeys($theirs)->map(fn (array $entry, int $franchise) => [
            'franchise' => $entry['franchise'],
            'my_score' => $entry['score'],
            'their_score' => $theirs[$franchise]['score'],
            'difference' => round(abs($entry['score'] - $theirs[$franchise]['score']), 1),
        ])->values();
        $count = $common->count();
        if ($count < self::MINIMUM_COMMON) {
            return ['percent' => null, 'common_count' => $count, 'agreements' => [], 'disagreement' => null];
        }

        $similarity = 100 - $common->avg('difference') * 10;
        $confidence = min(1, $count / self::FULL_CONFIDENCE);
        $percent = (int) round(max(0, min(100, 50 + ($similarity - 50) * $confidence)));

        // Concordâncias: menor diferença primeiro e, no empate, o que os dois mais gostam.
        $agreements = $common->sortBy([
            ['difference', 'asc'],
            fn (array $a, array $b) => ($b['my_score'] + $b['their_score']) <=> ($a['my_score'] + $a['their_score']),
        ])->take(3)->values()->all();
        $disagreement = $common->sortByDesc('difference')->first();

        return [
            'percent' => $percent,
            'common_count' => $count,
            'agreements' => $agreements,
            'disagreement' => $disagreement['difference'] >= 2 ? $disagreement : null,
        ];
    }

    /**
     * Nota efetiva (manual ou média das temporadas) de cada franquia da pessoa, por id.
     *
     * @return Collection<int, array{score: float, franchise: array{id: int, title: string, title_english: string|null, image: string|null}}>
     */
    private function scores(User $viewer, User $owner): Collection
    {
        return $this->mapScores($this->visibleLists($viewer)->where('franchise_lists.user_id', $owner->id)->get());
    }

    private function visibleLists(User $viewer)
    {
        return FranchiseList::visibleTo($viewer)->with('franchise.representative.images')->withAvg('seasons', 'score');
    }

    /**
     * @param  Collection<int, FranchiseList>  $lists
     * @return Collection<int, array{score: float, franchise: array{id: int, title: string, title_english: string|null, image: string|null}>}
     */
    private function mapScores(Collection $lists): Collection
    {
        return $lists
            ->map(fn (FranchiseList $list) => ['list' => $list, 'score' => $list->effectiveScore()])
            ->filter(fn (array $entry) => $entry['score'] !== null)
            ->mapWithKeys(fn (array $entry) => [$entry['list']->franchise_id => [
                'score' => (float) $entry['score'],
                'franchise' => [
                    'id' => $entry['list']->franchise->id,
                    'title' => $entry['list']->franchise->title,
                    'title_english' => $entry['list']->franchise->title_english,
                    'image' => $entry['list']->franchise->representative?->coverImageUrl(),
                ],
            ]]);
    }
}
