<?php

namespace App\Http\Middleware;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeVideo;
use App\Models\Character;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use App\Models\UserBlock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictAdultContent
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->route()->parameters() as $model) {
            if ($request->is('api/v1/moderation/*')) {
                continue;
            }
            if ($model instanceof User) {
                abort_if($model->suspended_at !== null, 404);
            }
            $ownerId = match (true) {
                $model instanceof User => $model->id,
                $model instanceof FranchiseList, $model instanceof AnimeVideo => $model->user_id,
                default => null,
            };
            if ($ownerId !== null && $request->user() && ! $request->is('api/v1/users/*/block')) {
                abort_unless(User::active()->whereKey($ownerId)->exists(), 404);
                // Quem bloqueou ainda abre o cartão básico do perfil, para poder desbloquear.
                $ownBlock = $request->routeIs('profile.show')
                    && UserBlock::where('blocker_id', $request->user()->id)->where('blocked_id', $ownerId)->exists();
                abort_if(! $ownBlock && $request->user()->hasBlockedInteractionWith($ownerId), 404);
            }
            if ($model instanceof Anime) {
                abort_unless(Anime::forActiveProvider()->withoutHentai()->whereKey($model->id)->exists(), 404);
            }

            if ($model instanceof Character) {
                abort_unless(Character::forActiveProvider()->withoutAdultOnly()->whereKey($model->id)->exists(), 404);
            }

            $franchiseId = match (true) {
                $model instanceof FranchiseList, $model instanceof AnimeVideo => $model->franchise_id,
                $model instanceof AnimeList => $model->franchiseList?->franchise_id,
                default => null,
            };

            if ($franchiseId !== null) {
                abort_unless(Franchise::forActiveProvider()->withoutHentai()->whereKey($franchiseId)->exists(), 404);
            }
        }

        if ($request->isMethod('POST') || $request->isMethod('PUT') || $request->isMethod('PATCH')) {
            $franchiseId = $request->input('franchise_id');
            $validatedId = is_scalar($franchiseId) ? filter_var($franchiseId, FILTER_VALIDATE_INT) : false;
            if ($validatedId !== false && $validatedId > 0 && Franchise::whereKey($validatedId)->exists()) {
                abort_unless(Franchise::forActiveProvider()->withoutHentai()->whereKey($validatedId)->exists(), 404);
            }
        }

        return $next($request);
    }
}
