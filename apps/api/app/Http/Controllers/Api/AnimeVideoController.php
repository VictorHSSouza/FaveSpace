<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAnimeVideoRequest;
use App\Http\Requests\UpdateAnimeVideoRequest;
use App\Http\Resources\AnimeVideoResource;
use App\Models\AnimeVideo;
use App\Models\AnimeVideoSource;
use App\Models\AnimeVideoType;
use App\Services\ContentVisibility;
use App\Services\FranchiseService;
use App\Services\ReviewVersionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnimeVideoController extends Controller
{
    public function __construct(private FranchiseService $franchiseService) {}

    public function types(Request $request)
    {
        $this->authorize('viewAny', AnimeVideo::class);

        return response()->json([
            'data' => AnimeVideoType::query()->orderBy('name')->get(['id', 'name', 'description']),
        ]);
    }

    public function sources(Request $request)
    {
        $this->authorize('viewAny', AnimeVideo::class);

        return response()->json([
            'data' => AnimeVideoSource::query()->orderBy('name')->get(['id', 'name', 'description']),
        ]);
    }

    public function me(Request $request)
    {
        $this->authorize('viewAny', AnimeVideo::class);

        $videos = AnimeVideo::query()
            ->available()

            ->with(['type', 'source', 'user'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(25);

        return AnimeVideoResource::collection($videos);
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', AnimeVideo::class);
        $request->validate([
            'franchise_id' => ['sometimes', 'integer', 'min:1'],
            'type' => ['sometimes', 'string', 'max:100'],
            'source' => ['sometimes', 'string', 'max:100'],
        ]);

        $videos = AnimeVideo::query()
            ->available()

            ->with(['type', 'source', 'user'])
            ->visibleTo($request->user())
            ->when($request->filled('franchise_id'), function ($query) use ($request) {
                $query->where('franchise_id', (int) $request->input('franchise_id'));
            })
            ->when($request->filled('type'), function ($query) use ($request) {
                $type = $request->input('type');
                $query->whereHas('type', function ($builder) use ($type) {
                    ctype_digit((string) $type) ? $builder->whereKey((int) $type) : $builder->where('name', $type);
                });
            })
            ->when($request->filled('source'), function ($query) use ($request) {
                $source = $request->input('source');
                $query->whereHas('source', function ($builder) use ($source) {
                    ctype_digit((string) $source) ? $builder->whereKey((int) $source) : $builder->where('name', $source);
                });
            })
            ->latest()
            ->paginate(25);

        return AnimeVideoResource::collection($videos);
    }

    public function byFranchise(Request $request, int $franchise)
    {
        $this->authorize('viewAny', AnimeVideo::class);

        $franchiseModel = $this->franchiseService->resolve($franchise);

        if (! $franchiseModel) {
            abort(404);
        }

        $videos = AnimeVideo::query()
            ->available()

            ->with(['type', 'source', 'user'])
            ->where('franchise_id', $franchiseModel->id)
            ->visibleTo($request->user())
            ->latest()
            ->paginate(25);

        return AnimeVideoResource::collection($videos);
    }

    public function store(StoreAnimeVideoRequest $request)
    {
        $video = DB::transaction(function () use ($request) {
            $owner = ContentVisibility::lockOwner($request->user()->id);
            $visibility = ReviewVersionService::visibility($request->validated(), default: 'private');
            ContentVisibility::validate($owner, $visibility);

            return AnimeVideo::create([
                'user_id' => $request->user()->id,
                'franchise_id' => (int) $request->input('franchise_id'),
                'anime_video_type_id' => (int) $request->input('anime_video_type_id'),
                'anime_video_source_id' => (int) $request->input('anime_video_source_id'),
                'title' => $request->input('title'),
                'description' => $request->input('description'),
                'url' => $request->input('url'),
                'thumbnail_url' => $request->input('thumbnail_url'),
                'visibility' => $visibility,
            ])->load(['type', 'source', 'user']);
        });

        return (new AnimeVideoResource($video))
            ->response()
            ->setStatusCode(201);
    }

    public function show(AnimeVideo $animeVideo)
    {
        $this->authorize('view', $animeVideo);

        $animeVideo->load(['type', 'source', 'user']);

        return new AnimeVideoResource($animeVideo);
    }

    public function update(UpdateAnimeVideoRequest $request, AnimeVideo $animeVideo)
    {
        $data = $request->safe()->only([
            'franchise_id',
            'anime_video_type_id',
            'anime_video_source_id',
            'title',
            'description',
            'url',
            'thumbnail_url',
        ]);

        if (($visibility = ReviewVersionService::visibility($request->validated())) !== null) {
            $data['visibility'] = $visibility;
        }

        $animeVideo = DB::transaction(function () use ($animeVideo, $data) {
            $owner = ContentVisibility::lockOwner($animeVideo->user_id);
            $video = AnimeVideo::whereKey($animeVideo->id)->lockForUpdate()->firstOrFail();
            ContentVisibility::validate($owner, $data['visibility'] ?? $video->visibility);
            $video->update($data);

            return $video->load(['type', 'source', 'user']);
        });

        return new AnimeVideoResource($animeVideo);
    }

    public function destroy(AnimeVideo $animeVideo)
    {
        $this->authorize('delete', $animeVideo);

        DB::transaction(function () use ($animeVideo): void {
            ContentVisibility::lockOwner($animeVideo->user_id);
            $animeVideo->delete();
        });

        return response()->json([
            'message' => 'Video deleted successfully.',
        ]);
    }
}
