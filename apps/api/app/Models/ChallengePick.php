<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Uma posição do Top: um personagem, um casal, um trio… */
class ChallengePick extends Model
{
    protected $fillable = ['challenge_entry_id', 'position', 'group_key'];

    /** Pontos por posição: 1º vale 5, 2º vale 4… */
    public static function points(int $position): int
    {
        return max(1, 6 - $position);
    }

    /** Chave do grupo, igual para qualquer ordem dos mesmos personagens. */
    public static function groupKey(array $characterIds): string
    {
        $ids = array_map('intval', $characterIds);
        sort($ids);

        return implode('-', $ids);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(ChallengeEntry::class, 'challenge_entry_id');
    }

    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class, 'challenge_pick_characters')
            ->withPivot('slot')->orderByPivot('slot');
    }
}
