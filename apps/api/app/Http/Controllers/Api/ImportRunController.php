<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportAnimeRequest;
use App\Http\Requests\ImportCharacterRequest;
use App\Jobs\ImportCatalog;
use App\Models\ImportRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ImportRunController extends Controller
{
    public function anime(ImportAnimeRequest $request): JsonResponse
    {
        return $this->enqueue($request, 'anime', [
            'page' => $request->integer('page', 1),
            'limit' => $request->integer('limit', (int) config('services.anime.limit', 10)),
        ]);
    }

    public function character(ImportCharacterRequest $request): JsonResponse
    {
        return $this->enqueue($request, 'character', [
            'external_id' => (int) $request->input('external_id', $request->input('mal_id')),
        ]);
    }

    private function enqueue(Request $request, string $kind, array $parameters): JsonResponse
    {
        abort_unless($request->user()->can($kind.'.import'), 403);
        abort_if(config('services.anime.provider') === 'anilist' && app()->isProduction() && ! config('services.anilist.public_use_approved'), 503, 'Public use of this provider has not been approved.');
        $run = DB::transaction(function () use ($request, $kind, $parameters): ImportRun {
            $run = ImportRun::create([
                'user_id' => $request->user()->id, 'source' => config('services.anime.provider'),
                'kind' => $kind, 'parameters' => $parameters, 'status' => 'queued',
            ])->refresh();
            ImportCatalog::dispatch($run->id)->onConnection('database')->afterCommit();

            return $run;
        });

        return response()->json(['data' => $run], 202);
    }

    public function show(Request $request, ImportRun $importRun): JsonResponse
    {
        abort_unless($importRun->user_id === $request->user()->id && $request->user()->can($importRun->kind.'.import'), 403);

        return response()->json(['data' => $importRun]);
    }

    public function destroy(Request $request, ImportRun $importRun): JsonResponse
    {
        abort_unless($importRun->user_id === $request->user()->id && $request->user()->can($importRun->kind.'.import'), 403);
        ImportRun::whereKey($importRun->id)->whereIn('status', ['queued', 'running'])->update(['status' => 'cancelled']);

        return response()->json(['data' => $importRun->fresh()]);
    }
}
