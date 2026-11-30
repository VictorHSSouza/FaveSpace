<?php

namespace App\Services;

use App\Models\AnimeList;
use App\Models\CharacterList;
use App\Models\FranchiseList;
use App\Models\PersonalTier;
use App\Models\TierSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TierService
{
    public const DEFAULTS = ['S' => 9, 'A' => 8, 'B' => 7, 'C' => 6, 'D' => 5, 'E' => 4, 'F' => 0];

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

    public static function replace(User $owner, string $category, array $data): TierSetting
    {
        return DB::transaction(function () use ($owner, $category, $data) {
            ContentVisibility::lockOwner($owner->id);
            $setting = self::ensure($owner->id, $category);
            abort_unless($setting->revision === (int) $data['expected_revision'], 409, 'Tier settings changed. Reload before saving.');
            $tiers = collect($data['tiers']);
            $mins = $tiers->pluck('minimum_score')->map(fn ($v) => (float) $v)->all();
            if (count(array_unique($mins)) !== count($mins) || min($mins) !== 0.0 || $mins !== collect($mins)->sortDesc()->values()->all()) {
                throw ValidationException::withMessages(['tiers' => 'Use distinct descending lower bounds including zero.']);
            }
            $ids = $tiers->pluck('id')->filter()->all();
            if (count($ids) !== count(array_unique($ids)) || $setting->tiers()->whereIn('id', $ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['tiers' => 'Tier IDs must belong to this scale and be distinct.']);
            }
            $removed = $setting->tiers()->whereNotIn('id', $ids)->pluck('id');
            if (self::entries($owner->id, $category)->where('tier_mode', 'manual')->whereIn('tier_id', $removed)->exists()) {
                throw ValidationException::withMessages(['tiers' => 'Move manual entries before deleting their tier.']);
            }
            $setting->tiers()->whereIn('id', $removed)->delete();
            foreach ($data['tiers'] as $rank => $definition) {
                $values = collect($definition)->only(['name', 'minimum_score'])->all() + ['rank' => $rank];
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

    public static function sort(Builder $query, string $table, array $filters): void
    {
        $direction = ($filters['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $query->orderByRaw("{$table}.tier_id IS NULL ASC")->orderByRaw("(SELECT rank FROM personal_tiers WHERE personal_tiers.id={$table}.tier_id) {$direction}")->orderBy($table.'.tier_position')->orderBy($table.'.id');
    }

    public static function position(User $owner, string $category, int $id, array $data): TierSetting
    {
        return DB::transaction(function () use ($owner, $category, $id, $data) {
            ContentVisibility::lockOwner($owner->id);
            $setting = self::ensure($owner->id, $category);
            abort_unless($setting->revision === (int) $data['expected_revision'], 409, 'Tier settings changed. Reload before sorting.');
            $entry = self::entries($owner->id, $category)->findOrFail($id);
            abort_if($entry->tier_id === null, 422, 'Choose a tier before ordering.');
            $ids = self::entries($owner->id, $category)->where('tier_id', $entry->tier_id)->whereKeyNot($id)->orderBy('tier_position')->orderBy('id')->pluck('id')->all();
            $before = isset($data['before_id']) ? (int) $data['before_id'] : null;
            $index = $before === null ? count($ids) : array_search($before, $ids, true);
            if ($index === false) {
                throw ValidationException::withMessages(['before_id' => 'Choose another item in the same tier and collection.']);
            }
            array_splice($ids, $index, 0, [$id]);
            foreach ($ids as $position => $item) {
                self::entries($owner->id, $category)->whereKey($item)->toBase()->update(['tier_position' => $position + 1]);
            }
            $setting->increment('revision');

            return $setting->fresh()->load('tiers');
        });
    }
}
