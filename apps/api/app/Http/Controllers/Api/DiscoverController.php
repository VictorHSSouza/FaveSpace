<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Franchise;
use App\Services\Recommendations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class DiscoverController extends Controller
{
    public function __construct(private Recommendations $recommendations) {}

    /** Seções do Explorar para quem está lendo. */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('anime.view'), 403);

        return response()->json(['data' => ['sections' => $this->recommendations->discover($request->user())]]);
    }

    /** "Não tenho interesse": a franquia deixa de ser sugerida. */
    public function dismiss(Request $request, Franchise $franchise): Response
    {
        DB::table('discover_dismissals')->insertOrIgnore([
            'user_id' => $request->user()->id, 'franchise_id' => $franchise->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->noContent();
    }

    public function restore(Request $request, Franchise $franchise): Response
    {
        DB::table('discover_dismissals')->where('user_id', $request->user()->id)->where('franchise_id', $franchise->id)->delete();

        return response()->noContent();
    }
}
