<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FavoriteFolderRequest;
use App\Models\FavoriteFolder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FavoriteFolderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->favoriteFolders()
            ->withCount(['favorites' => fn ($favorites) => $favorites->visibleTo($request->user())])
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25));
    }

    public function store(FavoriteFolderRequest $request): JsonResponse
    {
        try {
            $folder = DB::transaction(fn () => $request->user()->favoriteFolders()->create($request->validated()));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'This folder name is already in use.']);
        }

        return response()->json(['data' => $folder], 201);
    }

    public function show(Request $request, FavoriteFolder $favoriteFolder): JsonResponse
    {
        abort_unless($favoriteFolder->user_id === $request->user()->id, 404);
        $favoriteFolder->loadCount(['favorites' => fn ($favorites) => $favorites->visibleTo($request->user())]);

        return response()->json(['data' => $favoriteFolder]);
    }

    public function update(FavoriteFolderRequest $request, FavoriteFolder $favoriteFolder): JsonResponse
    {
        try {
            DB::transaction(fn () => $favoriteFolder->update($request->validated()));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'This folder name is already in use.']);
        }

        return response()->json(['data' => $favoriteFolder->fresh()]);
    }

    public function destroy(Request $request, FavoriteFolder $favoriteFolder): JsonResponse
    {
        abort_unless($favoriteFolder->user_id === $request->user()->id, 404);
        $favoriteFolder->delete();

        return response()->json(['message' => 'Folder deleted; favorites were kept without a folder.']);
    }
}
