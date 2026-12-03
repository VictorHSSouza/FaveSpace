<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TasteCompatibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompatibilityController extends Controller
{
    /**
     * "Você e a Marina são 82% compatíveis": compara as notas dos animes em comum.
     * `percent` é nulo com menos de três animes em comum.
     */
    public function show(Request $request, User $user, TasteCompatibility $compatibility): JsonResponse
    {
        $viewer = $request->user();
        abort_if($viewer->id === $user->id, 404);
        abort_if($user->suspended_at !== null || $viewer->hasBlockedInteractionWith($user->id), 404);

        return response()->json(['data' => $compatibility->between($viewer, $user)]);
    }
}
