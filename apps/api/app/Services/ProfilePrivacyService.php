<?php

namespace App\Services;

use App\Models\User;
use App\Visibility;
use Illuminate\Support\Facades\DB;

class ProfilePrivacyService
{
    public function __construct(private FollowService $follows) {}

    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $user = ContentVisibility::lockOwner($user->id);
            $before = $user->visibility;
            $user->fill($data)->save();
            if ($before !== $user->visibility) {
                $from = $user->visibility === 'private' ? 'public' : 'followers';
                $to = $user->visibility === 'private' ? 'followers' : 'public';
                $this->convertContent($user->id, $from, $to);
                foreach (['default_visibility', 'favorites_visibility'] as $setting) {
                    if ($user->{$setting} === $from) {
                        $user->forceFill([$setting => $to])->save();
                    }
                }
                if ($user->visibility === 'public') {
                    $this->follows->acceptPending($user);
                }
            }

            return $user;
        });
    }

    /**
     * Perfil, audiência padrão dos itens novos e, se pedido, a mesma audiência em tudo que já existe.
     * Também guarda a preferência de ver spoilers sem o aviso.
     */
    public function updateSettings(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            if (array_key_exists('visibility', $data)) {
                $user = $this->update($user, ['visibility' => $data['visibility']]);
            }
            $user = ContentVisibility::lockOwner($user->id);
            $audience = $data['default_visibility'] ?? $user->defaultContentVisibility();
            ContentVisibility::validate($user, $audience, 'default_visibility');
            if (array_key_exists('default_visibility', $data)) {
                $user->forceFill(['default_visibility' => $audience])->save();
            }
            if (array_key_exists('favorites_visibility', $data)) {
                ContentVisibility::validate($user, $data['favorites_visibility'], 'favorites_visibility');
                $user->forceFill(['favorites_visibility' => $data['favorites_visibility']])->save();
            }
            if (array_key_exists('show_spoilers', $data)) {
                $user->forceFill(['show_spoilers' => (bool) $data['show_spoilers']])->save();
            }
            if (array_key_exists('message_privacy', $data)) {
                $user->forceFill(['message_privacy' => $data['message_privacy']])->save();
            }
            if ($data['apply_to_existing'] ?? false) {
                $this->convertContent($user->id, null, $audience);
            }

            return $user;
        });
    }

    /**
     * Audiências que o conteúdo pode ter: perfil público não usa "seguidores" (todos podem
     * seguir) e perfil privado não usa "público".
     *
     * @return list<string>
     */
    public static function allowedAudiences(string $profile): array
    {
        $blocked = $profile === 'private' ? 'public' : 'followers';

        return array_values(array_filter(array_map(fn (Visibility $case) => $case->value, Visibility::cases()), fn (string $value) => $value !== $blocked));
    }

    /**
     * Troca a audiência do conteúdo do dono: só o que está em `$from`, ou tudo quando `$from` é nulo.
     */
    private function convertContent(int $owner, ?string $from, string $to): void
    {
        $change = ['visibility' => $to, 'is_public' => $to === 'public'];
        $only = fn ($query) => $from === null ? $query : $query->where('visibility', $from);
        foreach (['franchise_lists', 'anime_videos', 'character_lists'] as $table) {
            $only(DB::table($table)->where('user_id', $owner))->update($change);
        }
        $lists = fn () => DB::table('franchise_lists')->where('user_id', $owner)->select('id');
        $seasons = fn () => DB::table('anime_lists')->whereIn('franchise_list_id', $lists())->select('id');
        $characters = fn () => DB::table('character_lists')->where('user_id', $owner)->select('id');
        $only(DB::table('character_list_reviews')->whereIn('character_list_id', $characters()))->update($change);
        $only(DB::table('franchise_list_reviews')->whereIn('franchise_list_id', $lists()))->update($change);
        $only(DB::table('anime_list_reviews')->whereIn('anime_list_id', $seasons()))->update($change);
        $publications = DB::table('review_publications')->where(fn ($q) => $q->whereIn('franchise_list_id', $lists())->orWhereIn('anime_list_id', $seasons())->orWhereIn('character_list_id', $characters()));
        ($from === null ? $publications : $publications->where('history_visibility', $from))->update(['history_visibility' => $to]);
    }
}
