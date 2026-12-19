<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserProfileResource;
use App\Models\User;
use App\Services\TasteCompatibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FollowSuggestionController extends Controller
{
    private const LIMIT = 12;

    /**
     * Quem seguir: primeiro quem já segue você e você não segue de volta, depois quem é seguido
     * por mais gente que você segue, e por fim os perfis mais seguidos. Fica de fora quem você
     * já segue ou pediu para seguir, bloqueios, contas suspensas e você.
     */
    public function index(Request $request, TasteCompatibility $taste): JsonResponse
    {
        $viewer = $request->user();
        $following = DB::table('follows')->where('follower_id', $viewer->id)->select('following_id');
        $requested = DB::table('follow_requests')->where('requester_id', $viewer->id)->select('target_id');
        $mutuals = DB::table('follows')->whereIn('follower_id', $following)
            ->groupBy('following_id')->selectRaw('following_id AS user_id, COUNT(*) AS mutual_count');

        $users = User::query()->active()->whereKeyNot($viewer->id)->where('users.username', '<>', User::OFFICIAL_USERNAME)
            ->whereNotIn('users.id', $following)->whereNotIn('users.id', $requested)
            ->whereNotIn('users.id', $viewer->blockedUserIds())
            ->leftJoinSub($mutuals, 'suggestion_mutuals', 'suggestion_mutuals.user_id', '=', 'users.id')
            ->withAudienceState($viewer)->withCount(['followers', 'following'])
            ->addSelect(DB::raw('COALESCE(suggestion_mutuals.mutual_count, 0) AS mutual_count'))
            ->orderByDesc('follows_viewer')->orderByDesc(DB::raw('COALESCE(suggestion_mutuals.mutual_count, 0)'))
            ->orderByDesc('followers_count')->orderBy('users.id')
            ->limit(self::LIMIT)->get();

        $names = $this->mutualNames($viewer, $users->pluck('id')->all());
        $cards = $taste->cards($viewer, $users->pluck('id')->all());

        return response()->json(['data' => $users->map(fn (User $user) => [
            ...(new UserProfileResource($user))->resolve($request),
            'reason' => [
                'type' => $user->follows_viewer ? 'follows_you' : ((int) $user->mutual_count > 0 ? 'mutuals' : 'popular'),
                'mutual_count' => (int) $user->mutual_count,
                'mutuals' => $names[$user->id] ?? [],
            ],
            ...($cards[$user->id] ?? ['compatibility' => ['percent' => null, 'common_count' => 0], 'favorites' => []]),
        ])->values()]);
    }

    /**
     * Até dois nomes, por sugestão, de quem você segue e já segue essa pessoa.
     *
     * @param  list<int>  $ids
     * @return array<int, list<array{id: int, name: string}>>
     */
    private function mutualNames(User $viewer, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('follows as theirs')
            ->join('follows as mine', 'mine.following_id', '=', 'theirs.follower_id')
            ->join('users', 'users.id', '=', 'theirs.follower_id')
            ->where('mine.follower_id', $viewer->id)->whereIn('theirs.following_id', $ids)
            ->whereNull('users.suspended_at')->whereNotIn('users.id', $viewer->blockedUserIds())
            ->orderBy('users.name')->get(['theirs.following_id', 'users.id', 'users.name'])
            ->groupBy('following_id')
            ->map(fn ($rows) => $rows->take(2)->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name])->values()->all())
            ->all();
    }
}
