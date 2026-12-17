<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AchievementUnlocked;
use Illuminate\Support\Facades\DB;

/**
 * Conquistas leves para incentivar quem está começando. Cada uma é uma meta sobre algo que
 * já fica registrado (biblioteca, resenhas, desafios…), então são calculadas na hora e só a
 * data em que foram alcançadas é guardada. Uma vez ganha, a conquista não se perde.
 *
 * O grupo `first_steps` é a trilha "Primeiros passos": metas de uma vez que ensinam cada parte
 * do site, fechadas por `first_steps_done`. As do grupo `goals` são as metas maiores.
 */
class Achievements
{
    /**
     * @var array<string, array{name: string, description: string, icon: string, group: string, metric: string, target: int}>
     */
    public const CATALOG = [
        'first_anime' => ['name' => 'Primeiro passo', 'description' => 'Adicionou o primeiro anime à biblioteca.', 'icon' => 'list', 'group' => 'first_steps', 'metric' => 'library', 'target' => 1],
        'first_score' => ['name' => 'Primeira nota', 'description' => 'Deu nota a um anime.', 'icon' => 'star', 'group' => 'first_steps', 'metric' => 'scores', 'target' => 1],
        'first_tier' => ['name' => 'Primeiro tier', 'description' => 'Colocou um anime num tier.', 'icon' => 'tiers', 'group' => 'first_steps', 'metric' => 'tiers', 'target' => 1],
        'first_character' => ['name' => 'Personagem favorito', 'description' => 'Avaliou um personagem.', 'icon' => 'user', 'group' => 'first_steps', 'metric' => 'characters', 'target' => 1],
        'first_follow' => ['name' => 'Boa companhia', 'description' => 'Começou a seguir alguém.', 'icon' => 'heart', 'group' => 'first_steps', 'metric' => 'following', 'target' => 1],
        'first_review' => ['name' => 'Crítico estreante', 'description' => 'Escreveu a primeira resenha.', 'icon' => 'pencil', 'group' => 'first_steps', 'metric' => 'reviews', 'target' => 1],
        'first_challenge' => ['name' => 'Primeiro desafio', 'description' => 'Montou o primeiro Top num desafio.', 'icon' => 'trophy', 'group' => 'first_steps', 'metric' => 'challenges', 'target' => 1],
        'profile_bio' => ['name' => 'Cartão de visita', 'description' => 'Escreveu a bio do perfil.', 'icon' => 'chat', 'group' => 'first_steps', 'metric' => 'bio', 'target' => 1],
        'first_steps_done' => ['name' => 'Pronto para a jornada', 'description' => 'Completou todos os primeiros passos.', 'icon' => 'sparkles', 'group' => 'first_steps', 'metric' => 'first_steps', 'target' => 8],
        'library_10' => ['name' => 'Maratonista', 'description' => '10 animes na biblioteca.', 'icon' => 'list', 'group' => 'goals', 'metric' => 'library', 'target' => 10],
        'library_50' => ['name' => 'Otaku de carteirinha', 'description' => '50 animes na biblioteca.', 'icon' => 'star', 'group' => 'goals', 'metric' => 'library', 'target' => 50],
        'library_100' => ['name' => 'Lenda da biblioteca', 'description' => '100 animes na biblioteca.', 'icon' => 'trophy', 'group' => 'goals', 'metric' => 'library', 'target' => 100],
        'reviews_10' => ['name' => 'Voz da comunidade', 'description' => '10 resenhas escritas.', 'icon' => 'diary', 'group' => 'goals', 'metric' => 'reviews', 'target' => 10],
        'characters_10' => ['name' => 'Fã de carteirinha', 'description' => '10 personagens avaliados.', 'icon' => 'user', 'group' => 'goals', 'metric' => 'characters', 'target' => 10],
        'tier_complete' => ['name' => 'Tier list completa', 'description' => 'Pelo menos 10 animes, todos com tier.', 'icon' => 'tiers', 'group' => 'goals', 'metric' => 'tier_complete', 'target' => 1],
        'challenges_5' => ['name' => 'Juiz de plantão', 'description' => 'Votou em 5 desafios.', 'icon' => 'trophy', 'group' => 'goals', 'metric' => 'challenges', 'target' => 5],
        'quote_approved' => ['name' => 'Memória afiada', 'description' => 'Teve uma citação sugerida aprovada.', 'icon' => 'quote', 'group' => 'goals', 'metric' => 'quotes', 'target' => 1],
        'followers_10' => ['name' => 'Influente', 'description' => '10 pessoas seguem você.', 'icon' => 'heart', 'group' => 'goals', 'metric' => 'followers', 'target' => 10],
    ];

    /**
     * Metas que só outras pessoas fazem andar: podem ser alcançadas com a pessoa fora do site, então
     * chegam como aviso novo. As outras aparecem na hora e só ficam guardadas na lista de avisos.
     */
    private const BY_OTHERS = ['followers', 'quotes'];

    /**
     * A trilha chegou depois de muita gente já ter usado o site. Quem tem conta de antes ganha na
     * primeira visita os passos novos que já cumpriu, sem toast nem aviso: são passos, não novidade.
     */
    private const FIRST_STEPS_SINCE = '2026-12-18';

    /** Passos novos da trilha; os outros três já existiam antes dela. */
    private const NEW_STEPS = ['first_score', 'first_tier', 'first_character', 'first_follow', 'profile_bio', 'first_steps_done'];

    /**
     * Calcula o progresso, grava as conquistas recém-alcançadas e devolve tudo, na ordem do
     * catálogo: {key, name, description, icon, group, target, progress, earned_at, seen_at}.
     *
     * @return list<array<string, mixed>>
     */
    public function sync(User $user): array
    {
        $metrics = $this->metrics($user);
        $earned = DB::table('user_achievements')->where('user_id', $user->id)->get()->keyBy('key');
        // O fim da trilha conta os passos ganhos, mesmo os que deixaram de valer (ganha não se perde).
        $metrics['first_steps'] = collect(self::steps())->filter(fn (string $key) => $earned->has($key)
            || $metrics[self::CATALOG[$key]['metric']] >= self::CATALOG[$key]['target'])->count();
        $reached = fn (string $key) => $earned->has($key) || $metrics[self::CATALOG[$key]['metric']] >= self::CATALOG[$key]['target'];
        $new = array_values(array_filter(array_keys(self::CATALOG), fn (string $key) => ! $earned->has($key) && $reached($key)));
        if ($new !== []) {
            $this->earn($user, $new);
            $earned = DB::table('user_achievements')->where('user_id', $user->id)->get()->keyBy('key');
        }

        return collect(self::CATALOG)->map(fn (array $achievement, string $key) => [
            'key' => $key,
            'name' => $achievement['name'],
            'description' => $achievement['description'],
            'icon' => $achievement['icon'],
            'group' => $achievement['group'],
            'target' => $achievement['target'],
            'progress' => min($achievement['target'], $metrics[$achievement['metric']]),
            'earned_at' => $earned->get($key)?->earned_at,
            'seen_at' => $earned->get($key)?->seen_at,
        ])->values()->all();
    }

    /**
     * Alguém seguiu a pessoa ou aprovou uma citação dela: confere só essa meta, sem esperar a visita.
     * O que a outra pessoa fez já está gravado: uma falha aqui é registrada, mas não vira erro para
     * ela, e a conquista sai na próxima visita do dono.
     */
    public function check(int $userId, string $metric): void
    {
        rescue(fn () => $this->checkMetric($userId, $metric));
    }

    private function checkMetric(int $userId, string $metric): void
    {
        $earned = DB::table('user_achievements')->where('user_id', $userId)->pluck('key')->all();
        $missing = array_diff(array_keys(array_filter(self::CATALOG, fn (array $item) => $item['metric'] === $metric)), $earned);
        if ($missing === [] || ! $user = User::active()->find($userId)) {
            return;
        }
        $value = $this->fromOthers($user, $metric);
        $this->earn($user, array_values(array_filter($missing, fn (string $key) => $value >= self::CATALOG[$key]['target'])));
    }

    /**
     * Como um aviso apresenta as conquistas dele: nome e ícone da primeira, e quantas são.
     *
     * @param  list<string>  $keys
     * @return array{name: string, icon: string, count: int}
     */
    public static function summary(array $keys): array
    {
        $known = array_values(array_intersect($keys, array_keys(self::CATALOG)));
        $first = self::CATALOG[$known[0] ?? ''] ?? ['name' => 'Conquista', 'icon' => 'trophy'];

        return ['name' => $first['name'], 'icon' => $first['icon'], 'count' => max(1, count($known))];
    }

    /**
     * Os passos da trilha, sem o que a fecha.
     *
     * @return list<string>
     */
    public static function steps(): array
    {
        return array_keys(array_filter(self::CATALOG, fn (array $item, string $key) => $item['group'] === 'first_steps' && $key !== 'first_steps_done', ARRAY_FILTER_USE_BOTH));
    }

    /** @param  list<string>  $keys */
    private function earn(User $user, array $keys): void
    {
        $silent = $user->created_at !== null && $user->created_at->lt(self::FIRST_STEPS_SINCE)
            ? array_values(array_intersect($keys, self::NEW_STEPS)) : [];
        if ($silent !== []) {
            DB::table('user_achievements')->insertOrIgnore(array_map(
                fn (string $key) => ['user_id' => $user->id, 'key' => $key, 'earned_at' => now(), 'seen_at' => now()],
                $silent,
            ));
            $keys = array_values(array_diff($keys, $silent));
        }
        // Duas visitas ao mesmo tempo: só quem gravou a conquista avisa.
        $new = array_filter($keys, fn (string $key) => DB::table('user_achievements')
            ->insertOrIgnore(['user_id' => $user->id, 'key' => $key, 'earned_at' => now()]) === 1);
        [$others, $own] = collect($new)->partition(fn (string $key) => in_array(self::CATALOG[$key]['metric'], self::BY_OTHERS, true));
        foreach ([[$own, true], [$others, false]] as [$group, $quiet]) {
            if ($group->isNotEmpty()) {
                $user->notify(new AchievementUnlocked($group->values()->all(), $quiet));
            }
        }
    }

    private function fromOthers(User $user, string $metric): int
    {
        return match ($metric) {
            'quotes' => DB::table('character_quotes')->where('submitted_by', $user->id)->where('status', 'approved')->count(),
            'followers' => DB::table('follows')->where('following_id', $user->id)->count(),
        };
    }

    /**
     * @return array<string, int>
     */
    private function metrics(User $user): array
    {
        $lists = DB::table('franchise_lists')->where('user_id', $user->id);
        $libraryCount = (clone $lists)->count();
        $listIds = (clone $lists)->select('id');
        $characterIds = DB::table('character_lists')->where('user_id', $user->id)->select('id');
        $seasonIds = DB::table('anime_lists')->whereIn('franchise_list_id', $listIds)->select('id');
        $reviews = DB::table('franchise_list_reviews')->whereIn('franchise_list_id', $listIds)->distinct()->count('review_publication_id')
            + DB::table('anime_list_reviews')->whereIn('anime_list_id', $seasonIds)->distinct()->count('review_publication_id')
            + DB::table('character_list_reviews')->whereIn('character_list_id', $characterIds)->distinct()->count('review_publication_id');

        return [
            'library' => $libraryCount,
            // Cada resenha conta uma vez, mesmo com várias versões.
            'reviews' => $reviews,
            'characters' => DB::table('character_lists')->where('user_id', $user->id)->whereNotNull('score')->count(),
            'scores' => (int) ((clone $lists)->whereNotNull('score')->exists()
                || DB::table('anime_lists')->whereIn('franchise_list_id', $listIds)->whereNotNull('score')->exists()),
            'tiers' => (int) (clone $lists)->whereNotNull('tier_id')->exists(),
            'following' => DB::table('follows')->where('follower_id', $user->id)->count(),
            'bio' => (int) (trim((string) $user->bio) !== ''),
            'tier_complete' => (int) ($libraryCount >= 10 && ! (clone $lists)->whereNull('tier_id')->exists()),
            'challenges' => DB::table('challenge_entries')->where('user_id', $user->id)->count(),
            'quotes' => $this->fromOthers($user, 'quotes'),
            'followers' => $this->fromOthers($user, 'followers'),
        ];
    }
}
