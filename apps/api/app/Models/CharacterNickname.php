<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Apelido de um personagem. `origin`: `provider` (importação) ou `staff` (equipe). Tirar um da
 * importação só o esconde (`hidden_at`): assim a próxima importação não o traz de volta.
 */
class CharacterNickname extends Model
{
    public const PROVIDER = 'provider';

    public const STAFF = 'staff';

    protected $fillable = [
        'character_id',
        'nickname',
        'origin',
        'hidden_at',
    ];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('hidden_at'));
    }

    /**
     * Como o apelido aparece no site: sem o trecho final entre parênteses só com escrita japonesa
     * ("Deku (デク)" vira "Deku"). O texto guardado não muda.
     */
    public static function display(string $nickname): string
    {
        $clean = trim((string) preg_replace('/\s*[(（][\p{Hiragana}\p{Katakana}\p{Han}ー・\s]+[)）]\s*$/u', '', $nickname));

        return $clean !== '' ? $clean : trim($nickname);
    }

    /**
     * O apelido que explica por que o personagem apareceu na busca por `$term`, quando o nome não
     * explica: o que tem o texto como palavra inteira, senão o primeiro que o contém. Nulo se o nome
     * (ou o nome em japonês) já contém o texto.
     *
     * @param  iterable<self>  $nicknames
     */
    public static function matching(Character $character, iterable $nicknames, string $term): ?string
    {
        $term = mb_strtolower(trim($term));
        if ($term === '' || str_contains(mb_strtolower($character->name), $term) || str_contains(mb_strtolower((string) $character->name_kanji), $term)) {
            return null;
        }
        $containing = null;
        foreach ($nicknames as $nickname) {
            $label = mb_strtolower(self::display($nickname->nickname));
            if (! str_contains(mb_strtolower($nickname->nickname), $term)) {
                continue;
            }
            if (preg_match('/(^|\s)'.preg_quote($term, '/').'(\s|$)/u', $label)) {
                return self::display($nickname->nickname);
            }
            $containing ??= self::display($nickname->nickname);
        }

        return $containing;
    }

    public function character()
    {
        return $this->belongsTo(Character::class);
    }
}
