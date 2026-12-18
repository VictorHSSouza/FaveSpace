<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchUserRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserProfileResource;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\ProfilePrivacyService;
use App\Services\QueryFilters;
use App\Services\TasteCompatibility;
use App\Services\Usernames;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function show(Request $request, User $user)
    {
        $user = User::withAudienceState($request->user())->withCount(['followers', 'following'])->findOrFail($user->id);
        // Só quem bloqueou chega aqui; para quem foi bloqueado, o perfil não existe (RestrictAdultContent).
        $user->setAttribute('viewer_blocked', UserBlock::where('blocker_id', $request->user()->id)->where('blocked_id', $user->id)->exists());

        return new UserProfileResource($user);
    }

    /**
     * Finds other accounts by name or @username. Private profiles are listed too (only
     * their public card), so people can find them and send a follow request. Each result
     * carries the taste compatibility and up to three favorite covers the viewer can see.
     */
    public function search(SearchUserRequest $request, TasteCompatibility $taste)
    {
        $viewer = $request->user();
        $users = User::query()->active()->whereKeyNot($viewer->id)->whereNotIn('users.id', $viewer->blockedUserIds())
            ->tap(fn ($query) => QueryFilters::text($query, ['users.name', 'users.username'], ltrim($request->validated('q'), '@')))
            ->withAudienceState($viewer)->withCount(['followers', 'following'])
            ->orderBy('users.name')->orderBy('users.id')->paginate(20)->withQueryString();
        $cards = $taste->cards($viewer, $users->getCollection()->modelKeys());
        $users->getCollection()->each(fn (User $user) => $user->setAttribute('taste_card', $cards[$user->id]));

        return UserProfileResource::collection($users);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $user = User::withAudienceState($request->user())->withCount(['followers', 'following'])->findOrFail($user->id);

        return new UserProfileResource($user);
    }

    public function update(UpdateProfileRequest $request, ProfilePrivacyService $privacy)
    {
        $user = $request->user();
        $data = $request->validated();
        DB::transaction(function () use ($user, $privacy, $data): void {
            if (isset($data['username'])) {
                Usernames::change($user, $data['username']);
            }
            $privacy->update($user, Arr::except($data, 'username'));
        });
        $user = User::withAudienceState($request->user())->withCount(['followers', 'following'])->findOrFail($user->id);

        return new UserProfileResource($user);
    }
}
