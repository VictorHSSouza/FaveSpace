<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Avatars;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AvatarController extends Controller
{
    public function __construct(private Avatars $avatars) {}

    /** Troca a foto pelo quadrado recortado no site (512×512, WebP, JPEG ou PNG, até 1 MB). */
    public function store(Request $request): JsonResponse
    {
        $size = Avatars::SIZE;
        $request->validate(['image' => ['required', 'file', 'mimes:webp,jpg,jpeg,png', 'max:1024', "dimensions:width={$size},height={$size}"]]);

        return response()->json(['data' => ['avatar' => $this->avatars->store($request->user(), $request->file('image'))]]);
    }

    /** Remove a foto: o site volta a mostrar a inicial. */
    public function destroy(Request $request): JsonResponse
    {
        $this->avatars->remove($request->user());

        return response()->json(['data' => ['avatar' => null]]);
    }

    /**
     * Público: a imagem em si, porque avatares aparecem também em páginas abertas (tier list
     * compartilhada). O token muda a cada troca, então pode ficar em cache. Conta suspensa não mostra.
     */
    public function show(string $file): Response
    {
        $path = Avatars::DIRECTORY.'/'.$file;
        abort_unless(User::active()->where('avatar', $path)->exists() && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $file, [
            'Content-Type' => match (pathinfo($file, PATHINFO_EXTENSION)) {
                'webp' => 'image/webp',
                'jpg' => 'image/jpeg',
                default => 'image/png',
            },
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
