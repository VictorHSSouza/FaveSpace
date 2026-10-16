<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Genre;
use Illuminate\Http\Request;

class GenreController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $genres = Genre::all();
        return response()->json($genres);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'external_id' => 'required|integer',
            'mal_id' => 'nullable|integer',
            'source' => 'required|string',
            'name' => 'required|string',
            'slug' => 'required|string',
            'description' => 'nullable|string',
        ]);

        $genre = Genre::create($validatedData);

        return response()->json($genre, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Genre $genre)
    {
        return response()->json($genre);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Genre $genre)
    {
        $validatedData = $request->validate([
            'external_id' => 'sometimes|required|integer',
            'mal_id' => 'nullable|integer',
            'source' => 'sometimes|required|string',
            'name' => 'sometimes|required|string',
            'slug' => 'sometimes|required|string',
            'description' => 'nullable|string',
        ]);

        $genre->update($validatedData);

        return response()->json($genre);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Genre $genre)
    {
        $genre->delete();
        return response()->json(null, 204);
    }
}
