<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\TouchLastSeen;
use App\Models\AccessLog;
use App\Models\ContentReport;
use App\Models\MessageReport;
use App\Models\ModerationEvent;
use App\Models\User;
use App\Models\UserReport;
use App\Services\StaffRoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Acessos e sessões de uma conta, para investigar abuso: só quem tem `accounts.access` (admin).
 * Mostra IP e e-mail, que a moderação não vê.
 */
class AccountAccessController extends Controller
{
    /** "Online agora": atividade nos últimos minutos. Igual ao intervalo de `TouchLastSeen`. */
    public const ONLINE_MINUTES = TouchLastSeen::INTERVAL_MINUTES;

    /** Busca por nome de usuário, e-mail ou IP (o IP pode ser só o começo, como "200.10."). */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('accounts.access'), 403);
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q']);
        $term = mb_strtolower(ltrim($q, '@'));
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        $ids = [];
        if (preg_match('/^[0-9a-f:.]+$/i', $q) && preg_match('/[.:]/', $q)) {
            $ip = $q.'%';
            $ids = AccessLog::where('ip', 'like', $ip)->whereNotNull('user_id')->distinct()->limit(50)->pluck('user_id')
                ->merge(DB::table(config('session.table', 'sessions'))->where('ip_address', 'like', $ip)->whereNotNull('user_id')->distinct()->limit(50)->pluck('user_id'))
                ->unique()->all();
        }
        $users = User::query()
            // O escape vale igual no PostgreSQL e no SQLite (que não tem um padrão).
            ->where(fn (Builder $query) => $query->whereRaw("lower(username) like ? escape '\\'", [$like])
                ->orWhereRaw("lower(email) like ? escape '\\'", [$like])
                ->orWhereIn('id', $ids))
            ->orderBy('username')->limit(20)
            ->get(['id', 'name', 'username', 'email', 'avatar', 'suspended_at', 'deletion_requested_at', 'last_seen_at']);

        return response()->json(['data' => $users->map(fn (User $user): array => self::summary($user))->values()]);
    }

    /**
     * Quem usou o site nos últimos 5 minutos (a última atividade é gravada no máximo a cada 5), do
     * mais recente para o mais antigo, e quantas contas usaram nas últimas 24 horas.
     */
    public function online(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('accounts.access'), 403);
        $window = now()->subMinutes(self::ONLINE_MINUTES);
        $online = User::where('last_seen_at', '>=', $window);
        $users = (clone $online)->orderByDesc('last_seen_at')->orderBy('id')->limit(100)
            ->get(['id', 'name', 'username', 'email', 'avatar', 'suspended_at', 'deletion_requested_at', 'last_seen_at']);

        return response()->json([
            'data' => $users->map(fn (User $user): array => self::summary($user))->values(),
            'counts' => [
                'now' => $online->count(),
                'day' => User::where('last_seen_at', '>=', now()->subDay())->count(),
            ],
            'minutes' => self::ONLINE_MINUTES,
        ]);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->can('accounts.access'), 403);
        $user->load('roles:id,name');
        $sessions = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)
            ->orderByDesc('last_activity')->get(['ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session): array => [
                'kind' => 'browser', 'name' => AccessLog::summarize($session->user_agent), 'ip' => $session->ip_address,
                'last_used_at' => Carbon::createFromTimestamp($session->last_activity),
            ]);
        $tokens = $user->tokens()->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('id')->get(['name', 'last_used_at', 'created_at'])
            ->map(fn ($token): array => ['kind' => 'token', 'name' => $token->name, 'ip' => null, 'last_used_at' => $token->last_used_at ?? $token->created_at]);

        return response()->json(['data' => [
            'id' => $user->id, 'name' => $user->name, 'username' => $user->username, 'email' => $user->email,
            'pending_email' => $user->pending_email, 'avatar' => $user->avatar, 'status' => self::status($user),
            'roles' => $user->roles->pluck('name')->intersect([...StaffRoles::ROLES, 'user'])->sort()->values()->all(),
            'created_at' => $user->created_at, 'email_verified_at' => $user->email_verified_at,
            'terms_accepted_at' => $user->terms_accepted_at, 'last_login_at' => $user->last_login_at,
            'last_seen_at' => $user->last_seen_at, 'password_changed_at' => $user->password_changed_at,
            'username_changed_at' => $user->username_changed_at, 'suspended_at' => $user->suspended_at,
            'deletion_requested_at' => $user->deletion_requested_at,
            'reports' => [
                'received' => self::reportsReceived($user->id),
                'made' => UserReport::where('user_id', $user->id)->count() + ContentReport::where('user_id', $user->id)->count()
                    + MessageReport::where('user_id', $user->id)->count(),
            ],
            'push_devices' => $user->pushSubscriptions()->orderByDesc('id')->get(['device_name', 'last_used_at', 'created_at'])
                ->map(fn ($device): array => ['name' => $device->device_name, 'last_used_at' => $device->last_used_at, 'created_at' => $device->created_at])->values(),
            'sessions' => $sessions->concat($tokens)->values(),
        ]]);
    }

    /** Histórico de acessos dos últimos 6 meses, do mais novo para o mais antigo. */
    public function logs(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->can('accounts.access'), 403);
        $page = AccessLog::where('user_id', $user->id)->orderByDesc('id')->cursorPaginate(50, ['id', 'event', 'ip', 'agent', 'created_at']);

        return response()->json(['data' => $page->items(), 'next_cursor' => $page->nextCursor()?->encode()]);
    }

    /** Encerra todas as sessões, tokens e notificações da conta. Fica no histórico da moderação. */
    public function revoke(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->can('accounts.access'), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        abort_if($user->id === $request->user()->id, 422, 'Use "Sair de todos" in your own settings.');
        DB::transaction(function () use ($request, $user, $data): void {
            $user->revokeAllAccess();
            AccessLog::record($request, $user, 'sessions_revoked');
            ModerationEvent::record($request->user(), 'sessions_revoked', $data['reason'], 'user', $user->id, [], [], $user->id);
        });

        return response()->json(['message' => 'All access revoked.']);
    }

    /** @return array{id: int, name: string, username: string|null, email: string, avatar: string|null, status: string, last_seen_at: mixed} */
    private static function summary(User $user): array
    {
        return [
            'id' => $user->id, 'name' => $user->name, 'username' => $user->username, 'email' => $user->email,
            'avatar' => $user->avatar, 'status' => self::status($user), 'last_seen_at' => $user->last_seen_at,
        ];
    }

    private static function status(User $user): string
    {
        return match (true) {
            $user->isPendingDeletion() => 'deletion_requested',
            $user->suspended_at !== null => 'suspended',
            default => 'active',
        };
    }

    /** Denúncias contra o perfil, as mensagens, as resenhas e os comentários da conta. */
    private static function reportsReceived(int $userId): int
    {
        $owned = fn (string $relation) => fn (Builder $query) => $query->whereHas($relation, fn (Builder $list) => $list->where('user_id', $userId));

        return UserReport::where('reported_user_id', $userId)->count()
            + MessageReport::whereHas('message', fn (Builder $query) => $query->where('sender_id', $userId))->count()
            + ContentReport::where(fn (Builder $query) => $query
                ->whereHas('reviewComment', fn (Builder $comment) => $comment->where('user_id', $userId))
                ->orWhereHas('franchiseListReview', $owned('franchiseList'))
                ->orWhereHas('characterListReview', $owned('characterList'))
                ->orWhereHas('animeListReview', $owned('animeList.franchiseList')))->count();
    }
}
