<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\StaffRoles;
use App\Services\Usernames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A equipe do site: quem é admin, editor ou moderador. Só quem cuida dos papéis dá ou tira moderador. */
class TeamController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('roles.manage'), 403);
        $members = User::role(StaffRoles::ROLES)->with('roles:id,name')->orderBy('username')
            ->get(['id', 'name', 'username', 'avatar']);

        return response()->json(['data' => $members->map(fn (User $member): array => self::member($member))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('roles.manage'), 403);
        $data = $request->validate(['username' => ['required', 'string', 'max:30']]);
        $target = User::whereRaw('lower(username) = ?', [Usernames::normalize($data['username'])])->first();
        if (! $target) {
            throw ValidationException::withMessages(['username' => 'No account with this username.']);
        }
        StaffRoles::grant($target, 'moderator', $request->user(), 'Moderador pela tela da equipe.');

        return response()->json(['data' => self::member($target->fresh('roles'))], 201);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->can('roles.manage'), 403);
        StaffRoles::revoke($user, 'moderator', $request->user(), 'Moderação retirada pela tela da equipe.');

        return response()->json(['data' => self::member($user->fresh('roles'))]);
    }

    /** @return array{id: int, name: string, username: string, avatar: string|null, roles: list<string>} */
    private static function member(User $member): array
    {
        return [
            'id' => $member->id, 'name' => $member->name, 'username' => $member->username, 'avatar' => $member->avatar,
            'roles' => $member->roles->pluck('name')->intersect(StaffRoles::ROLES)->sort()->values()->all(),
        ];
    }
}
