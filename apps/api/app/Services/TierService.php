<?php

namespace App\Services;

use App\Models\AnimeList;
use App\Models\CharacterList;
use App\Models\FranchiseList;
use App\Models\PersonalTier;
use App\Models\TierSetting;
use App\Models\TierTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TierService
{
    public const DEFAULTS = ['S' => 9, 'A' => 8, 'B' => 7, 'C' => 6, 'D' => 5, 'E' => 4, 'F' => 0];

    /**
     * Cores da paleta que a pessoa pode dar a um tier, além de uma cor própria em `#rrggbb`; sem
     * cor, a web usa a da posição na escala.
     */
    public const COLORS = ['red', 'orange', 'yellow', 'lime', 'green', 'teal', 'blue', 'purple', 'fuchsia', 'pink', 'gray'];

    /** Uma cor da paleta ou uma cor própria (`#rrggbb`). */
    public static function colorPattern(): string
    {
        return '/^(?:'.implode('|', self::COLORS).'|#[0-9a-fA-F]{6})$/';
    }

    /** A nota que decide o tier: a da franquia ou, sem ela, a média das temporadas. */
    public static function scoreSql(string $table): string
    {
        return $table === 'franchise_lists'
            ? 'COALESCE(franchise_lists.score, (SELECT ROUND(CAST(AVG(anime_lists.score) AS NUMERIC), 1) FROM anime_lists WHERE anime_lists.franchise_list_id = franchise_lists.id))'
            : "{$table}.score";
    }

    public static function model(string $category): string
    {
        return match ($category) {
            'franchise' => FranchiseList::class,'anime' => AnimeList::class,'character' => CharacterList::class,default => abort(404)
        };
    }

    public static function entries(int $owner, string $category): Builder
    {
        $class = self::model($category);

        return $category === 'anime' ? $class::whereHas('franchiseList', fn ($q) => $q->where('user_id', $owner)) : $class::where('user_id', $owner);
    }

    public static function ensure(int $owner, string $category): TierSetting
    {
        self::model($category);
        $setting = TierSetting::firstOrCreate(['user_id' => $owner, 'category' => $category], ['revision' => 1]);
        if ($setting->wasRecentlyCreated) {
            foreach (self::DEFAULTS as $name => $minimum) {
                $setting->tiers()->create(['name' => $name, 'minimum_score' => $minimum, 'rank' => array_search($name, array_keys(self::DEFAULTS), true)]);
            }
        }

        return $setting;
    }

    /** The tiers of a scale without ids, for copying. Reading never creates the scale of the owner. */
    public static function scaleOf(User $owner, string $category): array
    {
        $tiers = TierSetting::where('user_id', $owner->id)->where('category', $category)->first()?->tiers
            ?? collect(self::DEFAULTS)->map(fn ($minimum, $name) => new PersonalTier(['name' => $name, 'minimum_score' => $minimum]))->values();

        return $tiers->values()->map(fn (PersonalTier $tier, int $rank) => [
            'name' => $tier->name, 'minimum_score' => $tier->minimum_score, 'rank' => $rank, 'color' => $tier->color,
        ])->all();
    }

    public static function sync(Model $entry, array $data = []): void
    {
        $category = match (true) {
            $entry instanceof FranchiseList => 'franchise',$entry instanceof AnimeList => 'anime',default => 'character'
        };
        $owner = $entry instanceof AnimeList ? $entry->franchiseList->user_id : $entry->user_id;
        $setting = self::ensure($owner, $category);
        $mode = $data['tier_mode'] ?? $entry->tier_mode ?? 'automatic';
        $previous = $entry->tier_id;
        if (array_key_exists('tier_id', $data) && ! isset($data['tier_mode'])) {
            $mode = 'manual';
        }
        if ($mode === 'manual') {
            $tierId = $data['tier_id'] ?? $previous;
            if (! $tierId || ! $setting->tiers()->whereKey($tierId)->exists()) {
                throw ValidationException::withMessages(['tier_id' => 'Choose a tier from your own category.']);
            }
        } else {
            if (array_key_exists('tier_id', $data) && $data['tier_id'] !== null) {
                throw ValidationException::withMessages(['tier_id' => 'Automatic mode does not accept a manual tier.']);
            }
            $score = $entry instanceof FranchiseList ? $entry->effectiveScore() : $entry->score;
            $tierId = $score === null ? null : $setting->tiers()->where('minimum_score', '<=', $score)->orderByDesc('minimum_score')->value('id');
        }
        $position = $entry->tier_position ?? 0;
        if ($previous != $tierId || ($tierId !== null && $position === 0)) {
            $position = $tierId === null ? 0 : 1 + (int) self::entries($owner, $category)->where('tier_id', $tierId)->max('tier_position');
        }
        $timestamps = $entry->timestamps;
        $entry->timestamps = false;
        $entry->forceFill(['tier_id' => $tierId, 'tier_mode' => $mode, 'tier_position' => $position])->saveQuietly();
        $entry->timestamps = $timestamps;
        if ($previous != $tierId) {
            $setting->increment('revision');
        }
        $entry->setRelation('tier', $tierId ? PersonalTier::find($tierId) : null);
    }

    /**
     * The validated tiers in scale order, with valid lower bounds. The validator may return the
     * items out of order when only some carry an optional field; the keys keep the order.
     */
    private static function orderedScale(array $tiers): Collection
    {
        $tiers = collect($tiers)->sortKeys()->values();
        $mins = $tiers->pluck('minimum_score')->map(fn ($v) => (float) $v)->all();
        if (count(array_unique($mins)) !== count($mins) || min($mins) !== 0.0 || $mins !== collect($mins)->sortDesc()->values()->all()) {
            throw ValidationException::withMessages(['tiers' => 'As notas mínimas precisam ser diferentes, em ordem decrescente, e o último tier começa em 0.']);
        }

        return $tiers;
    }

    /** Saves a template; one with the same name (ignoring case) is replaced. */
    public static function saveTemplate(User $owner, array $data): TierTemplate
    {
        $tiers = self::orderedScale($data['tiers'])->map(fn (array $tier) => [
            'name' => $tier['name'],
            'minimum_score' => (float) $tier['minimum_score'],
            'color' => $tier['color'] ?? null,
        ])->all();

        return DB::transaction(function () use ($owner, $data, $tiers) {
            ContentVisibility::lockOwner($owner->id);
            $saved = TierTemplate::where('user_id', $owner->id)->get();
            $template = $saved->first(fn (TierTemplate $other) => mb_strtolower($other->name) === mb_strtolower($data['name']));
            if (! $template && $saved->count() >= TierTemplate::MAX_PER_USER) {
                throw ValidationException::withMessages(['name' => 'Você já tem '.TierTemplate::MAX_PER_USER.' modelos salvos. Apague um para salvar outro.']);
            }
            $template ??= new TierTemplate(['user_id' => $owner->id]);
            $template->fill(['name' => $data['name'], 'tiers' => $tiers])->save();

            return $template;
        });
    }

    /**
     * Replaces the whole scale. Entries pinned by hand to a removed tier block the change, unless
     * `release_pinned` sends them back to the automatic tier of their score.
     */
    public static function replace(User $owner, string $category, array $data): TierSetting
    {
        return DB::transaction(function () use ($owner, $category, $data) {
            ContentVisibility::lockOwner($owner->id);
            $setting = self::ensure($owner->id, $category);
            abort_unless($setting->revision === (int) $data['expected_revision'], 409, 'A escala mudou em outra aba. Recarregue antes de salvar.');
            $tiers = self::orderedScale($data['tiers']);
            $ids = $tiers->pluck('id')->filter()->all();
            if (count($ids) !== count(array_unique($ids)) || $setting->tiers()->whereIn('id', $ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['tiers' => 'Algum tier enviado não pertence a esta escala. Recarregue a página.']);
            }
            $removed = $setting->tiers()->whereNotIn('id', $ids)->pluck('id');
            $pinned = self::entries($owner->id, $category)->where('tier_mode', 'manual')->whereIn('tier_id', $removed);
            if ($data['release_pinned'] ?? false) {
                $pinned->toBase()->update(['tier_mode' => 'automatic']);
            } elseif ($pinned->exists()) {
                throw ValidationException::withMessages(['tiers' => 'Mova os itens fixados à mão antes de remover o tier deles.']);
            }
            $setting->tiers()->whereIn('id', $removed)->delete();
            foreach ($tiers as $rank => $definition) {
                $values = collect($definition)->only(['name', 'minimum_score'])->all() + ['color' => $definition['color'] ?? null, 'rank' => $rank];
                isset($definition['id']) ? $setting->tiers()->whereKey($definition['id'])->update($values) : $setting->tiers()->create($values);
            }
            self::entries($owner->id, $category)->where('tier_mode', 'automatic')->orderBy('id')->chunkById(100, function ($entries) {
                foreach ($entries as $entry) {
                    self::sync($entry);
                }
            });
            $setting->increment('revision');

            return $setting->fresh()->load('tiers');
        });
    }

    /**
     * Ordem da tier list: tiers pela posição na escala; dentro de cada um, a ordem própria (se a
     * pessoa arrastou itens nele) ou a maior nota primeiro, empatando pelo que entrou antes.
     */
    public static function sort(Builder $query, string $table, array $filters): void
    {
        $direction = ($filters['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $custom = "COALESCE((SELECT custom_order FROM personal_tiers WHERE personal_tiers.id={$table}.tier_id), FALSE)";
        $score = self::scoreSql($table);
        $query->orderByRaw("{$table}.tier_id IS NULL ASC")
            ->orderByRaw("(SELECT rank FROM personal_tiers WHERE personal_tiers.id={$table}.tier_id) {$direction}")
            ->orderByRaw("CASE WHEN {$custom} THEN {$table}.tier_position ELSE 0 END")
            ->orderByRaw("CASE WHEN {$custom} OR {$score} IS NOT NULL THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN {$custom} THEN NULL ELSE {$score} END DESC")
            ->orderBy($table.'.id');
    }

    /** Volta um tier à ordem padrão (por nota). */
    public static function resetOrder(User $owner, string $category, int $tierId): TierSetting
    {
        return DB::transaction(function () use ($owner, $category, $tierId) {
            ContentVisibility::lockOwner($owner->id);
            $setting = self::ensure($owner->id, $category);
            $tier = $setting->tiers()->findOrFail($tierId);
            if ($tier->custom_order) {
                $tier->update(['custom_order' => false]);
                $setting->increment('revision');
            }

            return $setting->fresh()->load('tiers');
        });
    }

    /**
     * Places an entry before another one of the same tier (or at the end). With `tier_id`, first
     * moves it to that tier, pinning it there; with `tier_mode` automatic, only unpins it.
     */
    public static function position(User $owner, string $category, int $id, array $data): TierSetting
    {
        return DB::transaction(function () use ($owner, $category, $id, $data) {
            ContentVisibility::lockOwner($owner->id);
            $setting = self::ensure($owner->id, $category);
            abort_unless($setting->revision === (int) $data['expected_revision'], 409, 'A escala mudou em outra aba. Recarregue antes de reordenar.');
            $entry = self::entries($owner->id, $category)->findOrFail($id);
            if (($data['tier_mode'] ?? null) === 'automatic') {
                self::sync($entry, ['tier_mode' => 'automatic']);

                return $setting->fresh()->load('tiers');
            }
            if (isset($data['tier_id']) && (int) $data['tier_id'] !== (int) $entry->tier_id) {
                self::sync($entry, ['tier_mode' => 'manual', 'tier_id' => (int) $data['tier_id']]);
            }
            abort_if($entry->tier_id === null, 422, 'Choose a tier before ordering.');
            // Parte da ordem que está na tela (por nota, se o tier ainda não tinha ordem própria).
            $others = self::entries($owner->id, $category)->where('tier_id', $entry->tier_id)->whereKeyNot($id);
            self::sort($others, $entry->getTable(), []);
            $ids = $others->pluck($entry->getTable().'.id')->all();
            $before = isset($data['before_id']) ? (int) $data['before_id'] : null;
            $index = $before === null ? count($ids) : array_search($before, $ids, true);
            if ($index === false) {
                throw ValidationException::withMessages(['before_id' => 'Choose another item in the same tier and collection.']);
            }
            array_splice($ids, $index, 0, [$id]);
            foreach ($ids as $position => $item) {
                self::entries($owner->id, $category)->whereKey($item)->toBase()->update(['tier_position' => $position + 1]);
            }
            $setting->tiers()->whereKey($entry->tier_id)->update(['custom_order' => true]);
            $setting->increment('revision');

            return $setting->fresh()->load('tiers');
        });
    }
}
