<?php

namespace App\Services;

use App\Http\Resources\CharacterResource;
use App\Models\Challenge;
use App\Models\ChallengeEntry;
use App\Models\ChallengePick;
use App\Models\Character;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChallengeService
{
    /**
     * Grava (ou substitui) o Top da pessoa. `picks` vem na ordem do Top; cada item traz os
     * `character_ids` do grupo, na ordem em que devem aparecer ("A & B").
     *
     * @param  array{picks: list<array{character_ids: list<int>}>, caption?: string|null, visibility?: string}  $data
     */
    public function saveEntry(User $user, Challenge $challenge, array $data): ChallengeEntry
    {
        if (! $challenge->isOpen()) {
            throw ValidationException::withMessages(['challenge' => 'Este desafio não está recebendo votos.']);
        }
        $picks = array_values($data['picks']);
        if (count($picks) > $challenge->max_picks) {
            throw ValidationException::withMessages(['picks' => "Escolha no máximo {$challenge->max_picks}."]);
        }
        $keys = [];
        foreach ($picks as $index => $pick) {
            $ids = array_values(array_unique(array_map('intval', $pick['character_ids'])));
            if (count($ids) !== $challenge->group_size) {
                throw ValidationException::withMessages(["picks.{$index}.character_ids" => "Cada escolha precisa de {$challenge->group_size} personagem(ns) diferente(s)."]);
            }
            $key = ChallengePick::groupKey($ids);
            if (in_array($key, $keys, true)) {
                throw ValidationException::withMessages(["picks.{$index}" => 'Essa escolha já está no seu Top.']);
            }
            $keys[] = $key;
            $picks[$index]['character_ids'] = $ids;
        }
        $this->assertAllowedCharacters($challenge, collect($picks)->flatMap(fn ($pick) => $pick['character_ids'])->unique()->values()->all());

        return DB::transaction(function () use ($user, $challenge, $data, $picks, $keys): ChallengeEntry {
            $owner = ContentVisibility::lockOwner($user->id);
            $entry = ChallengeEntry::where('challenge_id', $challenge->id)->where('user_id', $owner->id)->lockForUpdate()->first();
            // Desafio é para mostrar: sem padrão escolhido, vale a audiência mais ampla do perfil.
            $visibility = $data['visibility'] ?? $entry?->visibility
                ?? $owner->default_visibility ?? ($owner->visibility === 'private' ? 'followers' : 'public');
            ContentVisibility::validate($owner, $visibility);
            $entry ??= new ChallengeEntry(['challenge_id' => $challenge->id, 'user_id' => $owner->id]);
            $entry->fill(['visibility' => $visibility, 'caption' => $data['caption'] ?? ($entry->exists ? $entry->caption : null)])->save();
            $entry->picks()->delete();
            foreach ($picks as $index => $pick) {
                $created = $entry->picks()->create(['position' => $index + 1, 'group_key' => $keys[$index]]);
                $created->characters()->attach(collect($pick['character_ids'])->mapWithKeys(fn (int $id, int $slot) => [$id => ['slot' => $slot + 1]])->all());
            }
            $entry->touch();

            return $entry;
        });
    }

    /**
     * Ranking por pontos (1º = 5 … 5º = 1); empate decidido por mais 1º lugares e depois por
     * mais votos. Com `$following`, só conta quem o leitor segue e cujo voto ele pode ver.
     *
     * @return array{participants: int, rows: list<array<string, mixed>>}
     */
    public function ranking(Challenge $challenge, User $viewer, bool $following = false, int $limit = 50): array
    {
        $entries = ChallengeEntry::query()->where('challenge_entries.challenge_id', $challenge->id)
            ->whereHas('user', fn ($users) => $users->active())
            ->whereNotIn('challenge_entries.user_id', $viewer->blockedUserIds());
        if ($following) {
            $entries->whereIn('challenge_entries.user_id', DB::table('follows')->where('follower_id', $viewer->id)->select('following_id'));
            AudienceAccess::constrain($entries, $viewer, 'challenge_entries.visibility', 'challenge_entries.user_id');
        }
        $participants = (clone $entries)->count();
        $rows = self::rankedGroups((clone $entries)->select('challenge_entries.id'))->limit($limit)->get();

        $characters = $this->characters($rows->flatMap(fn ($row) => explode('-', $row->group_key))->unique()->all());
        $mine = ChallengeEntry::where('challenge_id', $challenge->id)->where('user_id', $viewer->id)->first()
            ?->picks()->pluck('position', 'group_key') ?? collect();

        return [
            'participants' => $participants,
            'rows' => $rows->values()->map(fn ($row, int $index) => [
                'rank' => $index + 1,
                'group_key' => $row->group_key,
                'characters' => $this->ordered($row->group_key, $characters),
                'points' => (int) $row->points,
                'votes' => (int) $row->votes,
                'first_places' => (int) $row->first_places,
                'share' => $participants ? (int) round($row->votes / $participants * 100) : 0,
                'viewer_position' => $mine[$row->group_key] ?? null,
            ])->all(),
        ];
    }

    /**
     * Grupos de personagens dos votos dados, na ordem do ranking.
     *
     * @param  EloquentBuilder<ChallengeEntry>  $entryIds  consulta que seleciona só os ids dos votos
     */
    public static function rankedGroups(EloquentBuilder $entryIds): QueryBuilder
    {
        return DB::table('challenge_picks')->whereIn('challenge_entry_id', $entryIds)
            ->groupBy('group_key')
            ->selectRaw('group_key, SUM(6 - position) AS points, COUNT(*) AS votes, SUM(CASE WHEN position = 1 THEN 1 ELSE 0 END) AS first_places')
            ->orderByDesc('points')->orderByDesc('first_places')->orderByDesc('votes')->orderBy('group_key');
    }

    /**
     * Os três primeiros de cada desafio da lista, em `leaders`, com a mesma conta do ranking.
     * Fica nulo onde o leitor ainda não pode ver o ranking (aberto e sem o voto dele).
     *
     * @param  Collection<int, Challenge>  $challenges  vindos de uma consulta com `viewer_participated`
     */
    public function leaders(Collection $challenges, User $viewer, int $limit = 3): void
    {
        $challenges->each(fn (Challenge $challenge) => $challenge->setAttribute('leaders', null));
        $visible = $challenges->filter(fn (Challenge $challenge) => $challenge->status === 'closed'
            || ($challenge->ends_at !== null && $challenge->ends_at->isPast())
            || (bool) $challenge->viewer_participated);
        if ($visible->isEmpty()) {
            return;
        }

        $ids = $visible->pluck('id')->all();
        $entries = fn () => ChallengeEntry::query()->whereHas('user', fn ($users) => $users->active())
            ->whereNotIn('challenge_entries.user_id', $viewer->blockedUserIds());
        $participants = $entries()->whereIn('challenge_entries.challenge_id', $ids)
            ->groupBy('challenge_entries.challenge_id')
            ->selectRaw('challenge_entries.challenge_id, COUNT(*) AS total')->pluck('total', 'challenge_id');
        $rows = $visible->mapWithKeys(fn (Challenge $challenge) => [$challenge->id => self::rankedGroups(
            $entries()->where('challenge_entries.challenge_id', $challenge->id)->select('challenge_entries.id'),
        )->limit($limit)->get()]);
        $characters = $this->characters($rows->flatten(1)->flatMap(fn ($row) => explode('-', $row->group_key))->unique()->values()->all());
        $mine = DB::table('challenge_picks')
            ->join('challenge_entries', 'challenge_entries.id', '=', 'challenge_picks.challenge_entry_id')
            ->where('challenge_entries.user_id', $viewer->id)->whereIn('challenge_entries.challenge_id', $ids)
            ->get(['challenge_entries.challenge_id', 'challenge_picks.group_key', 'challenge_picks.position'])
            ->groupBy('challenge_id');

        $visible->each(function (Challenge $challenge) use ($participants, $rows, $characters, $mine): void {
            $total = (int) ($participants[$challenge->id] ?? 0);
            $positions = collect($mine->get($challenge->id))->pluck('position', 'group_key');
            $challenge->setAttribute('leaders', $rows[$challenge->id]->values()->map(fn ($row) => [
                'group_key' => $row->group_key,
                'characters' => $this->ordered($row->group_key, $characters),
                'share' => $total ? (int) round($row->votes / $total * 100) : 0,
                'viewer_position' => isset($positions[$row->group_key]) ? (int) $positions[$row->group_key] : null,
            ])->all());
        });
    }

    /** O leitor vê o ranking depois de votar, ou quando o desafio já acabou. */
    public function canSeeRanking(Challenge $challenge, User $viewer): bool
    {
        return $challenge->status === 'closed'
            || ($challenge->ends_at !== null && $challenge->ends_at->isPast())
            || ChallengeEntry::where('challenge_id', $challenge->id)->where('user_id', $viewer->id)->exists();
    }

    /**
     * @param  list<int>  $ids
     */
    private function assertAllowedCharacters(Challenge $challenge, array $ids): void
    {
        $allowed = Character::forActiveProvider()->withoutAdultOnly()->whereKey($ids);
        if ($franchises = $challenge->franchiseScope()) {
            $allowed->whereExists(fn ($query) => $query->selectRaw('1')->from('anime_character')
                ->join('animes', 'animes.id', '=', 'anime_character.anime_id')
                ->whereColumn('anime_character.character_id', 'characters.id')
                ->whereIn('animes.franchise_id', $franchises));
        }
        $missing = array_diff($ids, $allowed->pluck('characters.id')->all());
        if ($missing !== []) {
            throw ValidationException::withMessages(['picks' => 'Algum personagem escolhido não existe ou não vale neste desafio.']);
        }
    }

    /**
     * @param  list<int|string>  $ids
     * @return Collection<int, Character>
     */
    public function characters(array $ids): Collection
    {
        return Character::query()->withImage()->withOrigin()->whereKey(array_map('intval', $ids))->get()->keyBy('id');
    }

    /**
     * Personagens de um grupo na ordem da chave (ids crescentes).
     *
     * @param  Collection<int, Character>  $characters
     * @return list<array<string, mixed>>
     */
    private function ordered(string $key, Collection $characters): array
    {
        return collect(explode('-', $key))->map(fn ($id) => $characters->get((int) $id))->filter()
            ->map(fn (Character $character) => (new CharacterResource($character))->resolve())->values()->all();
    }
}
