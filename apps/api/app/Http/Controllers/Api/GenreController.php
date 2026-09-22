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
            'mal_id' => 'required|integer|unique:genres,mal_id',
            'name' => 'required|string|unique:genres,name',
            'slug' => 'required|string|unique:genres,slug',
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
            'mal_id' => 'sometimes|required|integer|unique:genres,mal_id,' . $genre->id,
            'name' => 'sometimes|required|string|unique:genres,name,' . $genre->id,
            'slug' => 'sometimes|required|string|unique:genres,slug,' . $genre->id,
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
