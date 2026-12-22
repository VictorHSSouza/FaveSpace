<?php

namespace App\Models;

use App\Models\Concerns\HasCatalogFavorites;
use App\Models\Concerns\HasDescriptions;
use App\Services\CatalogSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class Character extends Model
{
    use HasCatalogFavorites;
    use HasDescriptions;
    use HasFactory;

    /** As descrições publicadas, para a API escolher o idioma (HasDescriptions::describeIn). */
    protected $with = ['approvedDescriptions'];

    protected $fillable = [
        'external_id',
        'mal_id',
        'source',
        'name',
        'name_kanji',
        'birth_date',
        'gender',
        'age',
        'blood_type',
        'favourites',
        'url',
    ];

    protected $casts = [
        'external_id' => 'integer',
        'mal_id' => 'integer',
        'birth_date' => 'date',
        'favourites' => 'integer',
        'adult_only' => 'boolean',
    ];

    /** Uso interno da listagem; não sai na API. */
    protected $hidden = ['adult_only'];

    /** Texto do provedor, guardado em `descriptions`; a coluna `about` saiu da tabela. */
    protected function about(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->providerDescriptionText());
    }

    public function scopeForActiveProvider(Builder $query): Builder
    {
        return $query->where('source', config('services.anime.provider'));
    }

    public function scopeWithImage(Builder $query): Builder
    {
        return $query->addSelect([
            'image' => CharacterImage::select('image_url')
                ->whereColumn('character_images.character_id', 'characters.id')
                ->whereRaw("TRIM(image_url) <> ''")
                ->orderBy('id')
                ->limit(1),
        ]);
    }

    /** A franchise far less known than the character's biggest one (a PV, a CM, a music video) is not the origin. */
    private const ORIGIN_MIN_REACH = 0.2;

    /**
     * Adds the franchise the character comes from as origin_franchise_id, origin_title and
     * origin_title_english: the earliest one where they are a main character (else, where they
     * appear at all), leaving out the little-known ones next to their most popular franchise.
     */
    public function scopeWithOrigin(Builder $query): Builder
    {
        $appearances = fn (): QueryBuilder => DB::table('anime_character')
            ->join('animes', 'animes.id', '=', 'anime_character.anime_id')
            ->whereColumn('anime_character.character_id', 'characters.id')
            ->whereNotNull('animes.franchise_id')
            ->where(fn (QueryBuilder $animes) => $animes->whereNull('animes.is_adult')->orWhere('animes.is_adult', false))
            ->groupBy('animes.franchise_id')
            ->select('animes.franchise_id')
            ->selectRaw("MIN(CASE WHEN anime_character.role = 'MAIN' THEN 0 ELSE 1 END) AS billing")
            ->selectRaw('MIN(animes.start_date) AS first_date')
            ->selectRaw('MAX(COALESCE(animes.popularity, 0)) AS reach');
        $origin = fn (string $column): Builder => Franchise::query()
            ->select("franchises.{$column}")
            ->joinSub($appearances(), 'appearances', 'appearances.franchise_id', '=', 'franchises.id')
            ->orderBy('appearances.billing')
            ->orderByRaw('CASE WHEN appearances.reach >= '.self::ORIGIN_MIN_REACH.' * MAX(appearances.reach) OVER (PARTITION BY appearances.billing) THEN 0 ELSE 1 END')
            ->orderByRaw('appearances.first_date IS NULL')
            ->orderBy('appearances.first_date')
            ->orderBy('franchises.id')
            ->limit(1);

        return $query->addSelect([
            'origin_franchise_id' => $origin('id'),
            'origin_title' => $origin('title'),
            'origin_title_english' => $origin('title_english'),
        ]);
    }

    /**
     * Confere cada personagem pelos seus vínculos. A contagem impede o PostgreSQL de transformar a
     * subconsulta numa junção que calcula todos os personagens escondidos para conferir poucos.
     */
    public function scopeWithoutAdultOnly(Builder $query): Builder
    {
        return $query->where(fn (QueryBuilder $only) => self::constrainAdultOnly($only)->selectRaw('count(*)')
            ->whereColumn('anime_character.character_id', 'characters.id'), '=', 0);
    }

    /**
     * O mesmo, pela marca gravada (`adult_only`): para percorrer o catálogo inteiro. Quem mostra o
     * resultado confere os itens da página com `withoutAdultOnly`.
     */
    public function scopeListable(Builder $query): Builder
    {
        return $query->forActiveProvider()->where('characters.adult_only', false);
    }

    /**
     * Atualiza a marca `adult_only` depois de importar.
     *
     * @param  iterable<int>|null  $ids  só estes personagens; nulo: todos
     */
    public static function refreshAdultOnly(?iterable $ids = null): void
    {
        $hidden = self::constrainAdultOnly(DB::table('anime_character'))->select('anime_character.character_id');
        $scope = fn (): QueryBuilder => DB::table('characters')
            ->when($ids !== null, fn (QueryBuilder $query) => $query->whereIn('id', [...$ids]));

        $scope()->where('adult_only', false)->whereIn('id', clone $hidden)->update(['adult_only' => true]);
        $scope()->where('adult_only', true)->whereNotIn('id', clone $hidden)->update(['adult_only' => false]);
    }

    /** Personagens que estão num anime vedado e em nenhum permitido (sem anime nenhum, ficam de fora). */
    private static function constrainAdultOnly(QueryBuilder $query): QueryBuilder
    {
        return $query->from('anime_character')
            ->whereIn('anime_character.anime_id', DB::table('animes')->select('animes.id')
                ->where('animes.source', '<>', config('services.anime.provider'))
                ->orWhere('animes.is_adult', true)
                ->orWhereIn('animes.id', Anime::hentaiIds()))
            ->whereNotExists(fn (QueryBuilder $allowed) => $allowed->selectRaw('1')->from('anime_character as other')
                ->whereColumn('other.character_id', 'anime_character.character_id')
                ->whereIn('other.anime_id', Anime::forActiveProvider()->withoutHentai()->select('animes.id')));
    }

    public function scopeSearch(Builder $query, array $filters): Builder
    {
        return CatalogSearch::character($filters, $query);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(CharacterQuote::class);
    }

    public function animes()
    {
        return $this->belongsToMany(Anime::class, 'anime_character', 'character_id', 'anime_id')->withTimestamps()->withPivot('role');
    }

    public function characterNicknames()
    {
        return $this->hasMany(CharacterNickname::class);
    }

    /** Apelidos que o site mostra e que contam na busca: sem os que a equipe escondeu. */
    public function visibleNicknames()
    {
        return $this->hasMany(CharacterNickname::class)->whereNull('character_nicknames.hidden_at')->orderBy('character_nicknames.id');
    }

    /**
     * Apelidos como o site os mostra, sem repetir: "Deku" (da equipe) e "Deku (デク)" (da
     * importação) aparecem uma vez só.
     *
     * @return list<string>
     */
    public function nicknameLabels(): array
    {
        return $this->visibleNicknames->map(fn (CharacterNickname $nickname) => CharacterNickname::display($nickname->nickname))
            ->unique(fn (string $label) => mb_strtolower($label))->values()->all();
    }

    public function characterImages()
    {
        return $this->hasMany(CharacterImage::class);
    }

    public function voiceActors()
    {
        return $this->belongsToMany(VoiceActor::class, 'character_voice_actors', 'character_id', 'voice_actor_id')->withTimestamps()->withPivot('language');
    }
}
