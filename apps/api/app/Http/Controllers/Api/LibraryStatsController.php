<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FranchiseList;
use App\Models\User;
use App\Services\LibraryStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryStatsController extends Controller
{
    /**
     * Estatísticas da biblioteca de anime de uma pessoa, calculadas só com o que o leitor pode ver.
     * Perfil bloqueado ou suspenso responde 404 pelo middleware, como a própria biblioteca.
     */
    public function show(Request $request, User $user, LibraryStats $stats): JsonResponse
    {
        $this->authorize('viewAny', FranchiseList::class);

        return response()->json(['data' => $stats->for($request->user(), $user)]);
    }
}
