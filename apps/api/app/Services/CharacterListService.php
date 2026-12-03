<?php

namespace App\Services;

use App\Models\Character;
use App\Models\CharacterList;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CharacterListService
{
    public function save(User $viewer, array $data, ?CharacterList $entry = null): CharacterList
    {
        return DB::transaction(function () use ($viewer, $data, $entry) {
            $owner = ContentVisibility::lockOwner($viewer->id);
            if ($entry) {
                abort_unless($entry->user_id === $owner->id, 403);
                $entry = CharacterList::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            } else {
                Character::forActiveProvider()->withoutAdultOnly()->findOrFail($data['character_id']);
                abort_if(CharacterList::where('user_id', $owner->id)->where('character_id', $data['character_id'])->exists(), 422, 'Character already in collection.');
            }
            if ($entry) {
                abort_unless(Character::forActiveProvider()->withoutAdultOnly()->whereKey($entry->character_id)->exists(), 404);
            }
            $visibility = $data['visibility'] ?? $entry?->visibility ?? $owner->defaultContentVisibility();
            ContentVisibility::validate($owner, $visibility);
            $values = collect($data)->only(['score'])->all() + ['visibility' => $visibility];
            $creating = $entry === null;
            if ($entry) {
                $entry->fill($values)->save();
            } else {
                $entry = CharacterList::create($values + ['user_id' => $owner->id, 'character_id' => $data['character_id']]);
            }
            $before = $entry->reviewPublication->currentId();
            app(ReviewVersionService::class)->apply($entry, $data, $creating);
            if ($entry->reviewPublication()->firstOrFail()->currentId() !== $before) {
                $entry->forceFill(['review_updated_at' => now()])->save();
            }
            TierService::sync($entry, $data);

            return $entry->fresh()->load(['character' => fn ($characters) => $characters->withImage(), 'tier', 'reviewPublication', 'reviews' => fn ($q) => $q->current()->visibleTo($owner)->withInteractionCounts($owner)->withSavedState($owner)]);
        });
    }
}
