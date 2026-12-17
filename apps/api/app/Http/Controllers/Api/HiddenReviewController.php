<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Franchise;
use App\Services\ContentVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Animes com resenhas escondidas. Como nos spoilers, o texto continua na resposta e a interface põe
 * um aviso no lugar dele; nota e status seguem visíveis. Os IDs vão na sessão (User::sessionData).
 */
class HiddenReviewController extends Controller
{
    /** A lista inteira vai na sessão: precisa de um teto. */
    public const MAX = 500;

    public function index(Request $request): JsonResponse
    {
        $items = Franchise::query()->withoutHentai()->with('representative.images')
            ->join('hidden_review_franchises as hidden', 'hidden.franchise_id', '=', 'franchises.id')
            ->where('hidden.user_id', $request->user()->id)
            ->orderByDesc('hidden.id')->select('franchises.*')->paginate(25);

        return response()->json($items->through(fn (Franchise $franchise) => [
            'id' => $franchise->id, 'title' => $franchise->title, 'title_english' => $franchise->title_english,
            'image' => $franchise->representative?->coverImageUrl(),
        ]));
    }

    public function store(Request $request, int $franchise): Response
    {
        abort_unless($request->user()->can('anime.view'), 403);
        $id = Franchise::forActiveProvider()->withoutHentai()->findOrFail($franchise)->id;
        DB::transaction(function () use ($request, $id): void {
            $user = ContentVisibility::lockOwner($request->user()->id);
            $mine = DB::table('hidden_review_franchises')->where('user_id', $user->id);
            if ((clone $mine)->where('franchise_id', $id)->exists()) {
                return;
            }
            if ($mine->count() >= self::MAX) {
                throw ValidationException::withMessages(['franchise' => 'Você pode esconder as resenhas de até '.self::MAX.' animes.']);
            }
            DB::table('hidden_review_franchises')->insert(['user_id' => $user->id, 'franchise_id' => $id, 'created_at' => now()]);
        });

        return response()->noContent();
    }

    public function destroy(Request $request, int $franchise): Response
    {
        DB::table('hidden_review_franchises')->where('user_id', $request->user()->id)->where('franchise_id', $franchise)->delete();

        return response()->noContent();
    }
}
