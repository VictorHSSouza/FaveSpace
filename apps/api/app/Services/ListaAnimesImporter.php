<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\AnimeListScore;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\FranchiseListScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Grava na biblioteca de uma pessoa as entradas do ListaAnimes, com as datas originais: cada
 * entrada vira uma franquia na biblioteca, com as temporadas como no formulário do site, as
 * versões da resenha e o histórico de notas. Não passa pelo fluxo do formulário, então não gera
 * notificações nem sobe itens no feed (a franquia fica com a data da última atividade). Franquias
 * que a pessoa já tem são puladas, o que torna a importação repetível.
 */
class ListaAnimesImporter
{
    private const STATUSES = ['Completed', 'On Hold', 'Watching'];

    public function __construct(private FranchiseListService $lists) {}

    /**
     * Confere os dois arquivos sem gravar nada e devolve as entradas prontas para gravar.
     *
     * @param  array<string, mixed>  $import
     * @param  array<string, mixed>  $matches
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException com todos os problemas encontrados
     */
    public function prepare(array $import, array $matches): array
    {
        $matchByOrdem = collect($matches['entries'] ?? [])->keyBy('ordem');
        $errors = [];
        $prepared = [];

        foreach ($import['entries'] ?? [] as $entry) {
            $label = '#'.($entry['ordem'] ?? '?').' '.($entry['nome'] ?? '');
            try {
                $prepared[] = $this->prepareEntry($entry, $matchByOrdem->get($entry['ordem'] ?? null));
            } catch (InvalidArgumentException $e) {
                $errors[] = "{$label}: {$e->getMessage()}";
            }
        }

        $franchises = collect($prepared)->countBy('franchise_id')->filter(fn (int $count): bool => $count > 1)->keys();
        foreach ($franchises as $franchiseId) {
            $errors[] = "franquia {$franchiseId} aparece em mais de uma entrada";
        }
        if ($prepared === [] && $errors === []) {
            $errors[] = 'nenhuma entrada';
        }
        if ($errors !== []) {
            throw new InvalidArgumentException(implode("\n", $errors));
        }

        return $prepared;
    }

    /**
     * @param  list<array<string, mixed>>  $prepared
     * @return array{created: list<array<string, mixed>>, skipped: list<array<string, mixed>>}
     */
    public function import(User $user, array $prepared): array
    {
        // A visibilidade padrão da conta vale para tudo; conferida antes de gravar a primeira entrada.
        ContentVisibility::validate($user, $user->defaultContentVisibility());
        $statusIds = AnimeListStatus::query()->whereIn('status', self::STATUSES)->pluck('id', 'status');
        $created = [];
        $skipped = [];

        foreach ($prepared as $entry) {
            $done = DB::transaction(function () use ($user, $entry, $statusIds): bool {
                $owner = ContentVisibility::lockOwner($user->id);
                if (FranchiseList::query()->where('user_id', $owner->id)->where('franchise_id', $entry['franchise_id'])->exists()) {
                    return false;
                }
                $this->importEntry($owner, $entry, $statusIds->all());

                return true;
            });
            if ($done) {
                $created[] = $entry;
            } else {
                $skipped[] = $entry + ['reason' => 'franquia já está na biblioteca'];
            }
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<string, mixed>|null  $match
     * @return array<string, mixed>
     */
    private function prepareEntry(array $entry, ?array $match): array
    {
        if (! in_array($entry['status'] ?? null, self::STATUSES, true)) {
            throw new InvalidArgumentException('status desconhecido');
        }
        $anime = $this->anime($match);
        $startedAt = $this->date($entry['started_at'] ?? null);
        $completedAt = $this->date($entry['completed_at'] ?? null);
        if (($entry['status'] === 'Completed') !== ($completedAt !== null)) {
            throw new InvalidArgumentException('a data de conclusão vale só (e sempre) para Completed');
        }
        if ($startedAt && $completedAt && $completedAt->lt($startedAt)) {
            throw new InvalidArgumentException('conclusão antes do início');
        }

        $events = [];
        foreach ($entry['events'] ?? [] as $event) {
            $text = isset($event['text']) ? trim((string) $event['text']) : '';
            $events[] = ['at' => $this->date($event['at'] ?? null) ?? throw new InvalidArgumentException('evento sem data'),
                'score' => $this->score($event['score'] ?? null), 'text' => $text === '' ? null : $text];
        }
        for ($i = 1; $i < count($events); $i++) {
            if ($events[$i]['at']->lt($events[$i - 1]['at'])) {
                throw new InvalidArgumentException('eventos fora de ordem');
            }
        }
        if ($entry['status'] === 'Completed' && ! collect($events)->contains(fn (array $event): bool => $event['text'] !== null)) {
            throw new InvalidArgumentException('anime concluído sem resenha');
        }

        $extras = [];
        foreach ($entry['extra_entries'] ?? [] as $index => $extra) {
            $extraMatch = collect($match['extra_entries'] ?? [])->firstWhere('index', $index);
            $extraAnime = $this->anime($extraMatch);
            if ($extraAnime->franchise_id !== $anime->franchise_id) {
                throw new InvalidArgumentException("extra \"{$extra['nome']}\" é de outra franquia");
            }
            $extraCompleted = $this->date($extra['completed_at'] ?? null);
            if (($extra['status'] ?? null) !== 'Completed' || $extraCompleted === null) {
                throw new InvalidArgumentException("extra \"{$extra['nome']}\" precisa ser Completed com data");
            }
            $review = isset($extra['review']) ? trim((string) $extra['review']) : '';
            $extras[] = ['anime_id' => $extraAnime->id, 'completed_at' => $extraCompleted, 'score' => $this->score($extra['score'] ?? null), 'review' => $review === '' ? null : $review];
        }

        return [
            'ordem' => $entry['ordem'], 'nome' => trim((string) $entry['nome']),
            'anime_id' => $anime->id, 'franchise_id' => $anime->franchise_id,
            'status' => $entry['status'], 'started_at' => $startedAt, 'completed_at' => $completedAt,
            'progress' => isset($entry['progress']) ? (int) $entry['progress'] : null,
            'score' => $this->score($entry['score'] ?? null), 'events' => $events, 'extras' => $extras,
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<string, int>  $statusIds
     */
    private function importEntry(User $owner, array $entry, array $statusIds): void
    {
        $statusId = $statusIds[$entry['status']];
        $visibility = $owner->defaultContentVisibility();
        $first = collect([$entry['events'][0]['at'] ?? null, $entry['started_at'], $entry['completed_at']])->filter()->min();
        $last = collect([...array_column($entry['events'], 'at'), $entry['completed_at'], ...array_column($entry['extras'], 'completed_at')])->filter()->max();

        $list = new FranchiseList(['franchise_id' => $entry['franchise_id'], 'status_id' => $statusId, 'score' => $entry['score'], 'visibility' => $visibility]);
        $list->user_id = $owner->id;
        $list->completed_at = $entry['completed_at'];
        $this->stamp($list, $first)->save();

        $this->lists->createSeasonStubs($list);
        $seasons = AnimeList::query()->where('franchise_list_id', $list->id);
        $seasons->clone()->update(['created_at' => $first, 'updated_at' => $first]);
        if ($entry['status'] === 'Completed') {
            // Como no formulário: concluir a franquia conclui as temporadas que já tinham estreado,
            // na data da franquia. As que estrearam depois ficam sem status.
            $seasons->clone()
                ->whereHas('anime', fn ($anime) => $anime->releasedBy(FranchiseListService::completionDate($list)))
                ->update(['status_id' => $statusId, 'completed_at' => $entry['completed_at']]);
        } else {
            $seasons->clone()->where('anime_id', $entry['anime_id'])->update(['status_id' => $statusId, 'progress' => $entry['progress']]);
        }

        $previousScore = null;
        foreach ($entry['events'] as $event) {
            if ($event['text'] !== null) {
                $review = new FranchiseListReview(['review' => $event['text'], 'visibility' => $visibility, 'contains_spoilers' => false]);
                $review->franchise_list_id = $list->id;
                $this->stamp($review, $event['at'])->save();
            }
            // Como em recordScoreHistory: só entra no histórico quando a nota muda.
            if ($event['score'] !== null && $event['score'] !== $previousScore) {
                $score = new FranchiseListScore(['score' => $event['score']]);
                $score->franchise_list_id = $list->id;
                $this->stamp($score, $event['at'])->save();
                $previousScore = $event['score'];
            }
        }

        foreach ($entry['extras'] as $extra) {
            $season = AnimeList::query()->where('franchise_list_id', $list->id)->where('anime_id', $extra['anime_id'])->firstOrFail();
            AnimeList::query()->whereKey($season->id)->update(['status_id' => $statusIds['Completed'], 'completed_at' => $extra['completed_at'], 'score' => $extra['score'], 'updated_at' => $extra['completed_at'],
                // Resenha na data original: o feed a mostra no lugar certo, sem subir nada agora.
                'review_updated_at' => $extra['review'] !== null ? $extra['completed_at'] : null]);
            if ($extra['review'] !== null) {
                $review = new AnimeListReview(['review' => $extra['review'], 'visibility' => $visibility, 'contains_spoilers' => false]);
                $review->anime_list_id = $season->id;
                $this->stamp($review, $extra['completed_at'])->save();
            }
            if ($extra['score'] !== null) {
                $score = new AnimeListScore(['score' => $extra['score']]);
                $score->anime_list_id = $season->id;
                $this->stamp($score, $extra['completed_at'])->save();
            }
        }

        // Tier automático pela nota, como no formulário (sem mexer nas datas).
        AnimeList::query()->where('franchise_list_id', $list->id)->whereNotNull('score')->get()
            ->each(fn (AnimeList $season) => TierService::sync($season));
        TierService::sync($list->fresh());

        // O TracksWatchDates põe "agora" como início; aqui valem as datas do arquivo, e a franquia
        // fica com a data da última atividade para não subir no feed.
        FranchiseList::query()->whereKey($list->id)->update(['started_at' => $entry['started_at'], 'completed_at' => $entry['completed_at'], 'created_at' => $first, 'updated_at' => $last]);
    }

    private function stamp(Model $model, Carbon $at): Model
    {
        $model->created_at = $at;
        $model->updated_at = $at;

        return $model;
    }

    /**
     * O anime da correspondência. O id do provedor (`source` + `external_id`) vale em qualquer
     * banco com o mesmo catálogo; o `anime_id` local só é usado quando ele não vem.
     *
     * @param  array<string, mixed>|null  $match
     */
    private function anime(?array $match): Anime
    {
        $animes = Anime::query()->without('approvedDescriptions')->select(['id', 'franchise_id']);
        $anime = match (true) {
            is_string($match['source'] ?? null) && is_int($match['external_id'] ?? null) => $animes->where('source', $match['source'])->where('external_id', $match['external_id'])->first(),
            is_int($match['anime_id'] ?? null) => $animes->find($match['anime_id']),
            default => null,
        };
        if (! $anime || ! $anime->franchise_id) {
            throw new InvalidArgumentException('sem anime do catálogo (com franquia) na correspondência');
        }

        return $anime;
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}([+-]\d{2}:\d{2}|Z)$/', $value)) {
            throw new InvalidArgumentException("data inválida: {$value}");
        }

        return Carbon::parse($value)->setTimezone(config('app.timezone'));
    }

    private function score(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }
        if (! is_int($value) && ! is_float($value) || $value < 0 || $value > 10 || round((float) $value, 1) != $value) {
            throw new InvalidArgumentException("nota inválida: {$value}");
        }

        return (float) $value;
    }
}
