<?php

namespace App\Services;

use App\Models\AnimeList;
use App\Models\AnimeListReview;
use App\Models\ChallengeEntry;
use App\Models\CharacterList;
use App\Models\CharacterListReview;
use App\Models\FeedEvent;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registra o que sobe no feed, a partir dos próprios modelos (vale para a tela, o primeiro acesso
 * e as importações):
 * - `scored`: a primeira nota de uma entrada, ou uma nota a 1 ponto ou mais da última que subiu;
 * - `completed`: a entrada passou a concluída (corrigir a data não conta; a temporada só conta
 *   enquanto a franquia não está concluída, para concluir a franquia não gerar um evento por temporada);
 * - `reviewed`: uma versão nova da resenha, se a anterior que subiu tem mais de 24 horas;
 * - `challenge`: a entrada num desafio foi criada.
 * Progresso, privacidade, tier, favoritos e anotações não geram nada. Apagar a entrada apaga os
 * eventos dela. Alterações em massa (update direto no banco) não passam por aqui.
 */
class FeedEvents
{
    public const SCORE_STEP = 1.0;

    public const REVIEW_QUIET_HOURS = 24;

    /** @var array<string, true> Conexões em que a tabela já existe. */
    private static array $ready = [];

    public static function register(): void
    {
        FranchiseList::saved(function (FranchiseList $list): void {
            $context = ['user_id' => $list->user_id, 'franchise_id' => $list->franchise_id];
            self::afterSave($list, 'franchise', $context, completion: true);
        });
        AnimeList::saved(function (AnimeList $season): void {
            $parent = FranchiseList::query()->whereKey($season->franchise_list_id)->first(['id', 'user_id', 'franchise_id', 'completed_at']);
            if ($parent) {
                self::afterSave($season, 'season', ['user_id' => $parent->user_id, 'franchise_id' => $parent->franchise_id], completion: $parent->completed_at === null);
            }
        });
        CharacterList::saved(fn (CharacterList $entry) => self::afterSave($entry, 'character', ['user_id' => $entry->user_id, 'character_id' => $entry->character_id], completion: false));

        FranchiseListReview::created(function (FranchiseListReview $review): void {
            $list = FranchiseList::query()->find($review->franchise_list_id, ['id', 'user_id', 'franchise_id']);
            if ($list) {
                self::reviewed('franchise', $list->id, ['user_id' => $list->user_id, 'franchise_id' => $list->franchise_id], $review->created_at);
            }
        });
        AnimeListReview::created(function (AnimeListReview $review): void {
            $season = AnimeList::query()->with('franchiseList:id,user_id,franchise_id')->find($review->anime_list_id, ['id', 'franchise_list_id']);
            if ($season?->franchiseList) {
                self::reviewed('season', $season->id, ['user_id' => $season->franchiseList->user_id, 'franchise_id' => $season->franchiseList->franchise_id], $review->created_at);
            }
        });
        CharacterListReview::created(function (CharacterListReview $review): void {
            $entry = CharacterList::query()->find($review->character_list_id, ['id', 'user_id', 'character_id']);
            if ($entry) {
                self::reviewed('character', $entry->id, ['user_id' => $entry->user_id, 'character_id' => $entry->character_id], $review->created_at);
            }
        });
        ChallengeEntry::created(fn (ChallengeEntry $entry) => self::record('challenge', 'challenge', $entry->id, ['user_id' => $entry->user_id]));

        FranchiseList::deleting(function (FranchiseList $list): void {
            if (! self::ready()) {
                return;
            }
            FeedEvent::query()->where('subject_type', 'season')->whereIn('subject_id', AnimeList::query()->where('franchise_list_id', $list->id)->select('id'))->delete();
            self::forget('franchise', $list->id);
        });
        AnimeList::deleted(fn (AnimeList $season) => self::forget('season', $season->id));
        CharacterList::deleted(fn (CharacterList $entry) => self::forget('character', $entry->id));
        ChallengeEntry::deleted(fn (ChallengeEntry $entry) => self::forget('challenge', $entry->id));
    }

    /**
     * Durante as migrations antigas (que ainda usam os modelos) a tabela pode não existir:
     * nesse caso não há o que registrar, e o preenchimento dela cobre o histórico.
     */
    private static function ready(): bool
    {
        $connection = (new FeedEvent)->getConnectionName() ?? DB::getDefaultConnection();
        if (! isset(self::$ready[$connection]) && Schema::connection($connection)->hasTable('feed_events')) {
            self::$ready[$connection] = true;
        }

        return isset(self::$ready[$connection]);
    }

    /** @param  array<string, int|null>  $context */
    private static function afterSave(FranchiseList|AnimeList|CharacterList $entry, string $type, array $context, bool $completion): void
    {
        if (! self::ready()) {
            return;
        }
        $created = $entry->wasRecentlyCreated;
        if ($entry->score !== null && ($created || $entry->wasChanged('score'))) {
            self::scored($type, $entry->id, $context, (float) $entry->score);
        }
        if ($completion && $entry->completed_at !== null
            && ($created || ($entry->wasChanged('completed_at') && $entry->getRawOriginal('completed_at') === null))) {
            self::record('completed', $type, $entry->id, $context);
        }
    }

    /** @param  array<string, int|null>  $context */
    private static function scored(string $type, int $id, array $context, float $score): void
    {
        $last = FeedEvent::query()->where(['subject_type' => $type, 'subject_id' => $id, 'kind' => 'scored'])->latest('occurred_at')->latest('id')->value('score');
        if ($last === null || abs($score - (float) $last) >= self::SCORE_STEP) {
            self::record('scored', $type, $id, $context + ['score' => round($score, 1)]);
        }
    }

    /** @param  array<string, int|null>  $context */
    private static function reviewed(string $type, int $id, array $context, ?Carbon $at): void
    {
        if (! self::ready()) {
            return;
        }
        $at ??= now();
        $recent = FeedEvent::query()->where(['subject_type' => $type, 'subject_id' => $id, 'kind' => 'reviewed'])
            ->where('occurred_at', '>', $at->copy()->subHours(self::REVIEW_QUIET_HOURS))->exists();
        if (! $recent) {
            self::record('reviewed', $type, $id, $context, $at);
        }
    }

    /** @param  array<string, int|float|null>  $context */
    private static function record(string $kind, string $type, int $id, array $context, ?Carbon $at = null): void
    {
        if (! self::ready()) {
            return;
        }
        $event = FeedEvent::query()->create([...$context, 'kind' => $kind, 'subject_type' => $type, 'subject_id' => $id, 'occurred_at' => $at ?? now()]);
        FollowedActivity::recorded($event);
    }

    private static function forget(string $type, int $id): void
    {
        if (! self::ready()) {
            return;
        }
        FeedEvent::query()->where(['subject_type' => $type, 'subject_id' => $id])->delete();
    }
}
