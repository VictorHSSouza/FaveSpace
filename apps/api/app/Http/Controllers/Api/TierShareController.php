<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TierShare;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tier list compartilhada por link. A imagem é gerada no navegador (igual ao "Baixar") e
 * enviada aqui; o link fica o mesmo quando a pessoa republica e some quando ela desativa.
 */
class TierShareController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $shares = TierShare::where('user_id', $request->user()->id)->orderBy('category')->get();

        return response()->json(['data' => $shares->map(fn (TierShare $share) => $this->present($share))->values()]);
    }

    public function store(Request $request, string $category): JsonResponse
    {
        $request->validate(['image' => ['required', 'file', 'mimes:png', 'max:4096', 'dimensions:min_width=600,max_width=2400,max_height=16000']]);
        $user = $request->user();
        $existing = TierShare::where('user_id', $user->id)->where('category', $category)->first();
        $share = DB::transaction(function () use ($request, $user, $category, $existing): TierShare {
            $share = $existing ?? new TierShare(['user_id' => $user->id, 'category' => $category, 'token' => Str::random(20)]);
            $path = $request->file('image')->storeAs('tier-shares', "{$share->token}.png", 'local');
            $share->fill(['image_path' => $path]);
            // Republicar mantém o link e troca a versão da imagem (updated_at).
            $share->exists ? $share->touch() : $share->save();

            return $share;
        });

        return response()->json(['data' => $this->present($share)], $existing ? 200 : 201);
    }

    public function destroy(Request $request, string $category): JsonResponse
    {
        $share = TierShare::where('user_id', $request->user()->id)->where('category', $category)->first();
        if ($share) {
            Storage::disk('local')->delete($share->image_path);
            $share->delete();
        }

        return response()->json(['message' => 'Link desativado.']);
    }

    /** Público: quem publicou e de onde vem a imagem. */
    public function show(string $token): JsonResponse
    {
        $share = TierShare::live()->with('user:id,name,username,avatar')->where('token', $token)->firstOrFail();
        $share->increment('views');

        return response()->json(['data' => [
            ...$this->present($share),
            'owner' => [
                'id' => $share->user->id, 'name' => $share->user->name,
                'username' => $share->user->username, 'avatar' => $share->user->avatar,
            ],
        ]]);
    }

    /** Público: a imagem em si. */
    public function image(string $token): Response
    {
        $share = TierShare::live()->where('token', $token)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($share->image_path), 404);

        return Storage::disk('local')->response($share->image_path, "favespace-tierlist-{$share->category}.png", [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(TierShare $share): array
    {
        return [
            'category' => $share->category,
            'token' => $share->token,
            'share_url' => $share->shareUrl(),
            'app_url' => $share->appUrl(),
            'image_url' => $share->imageUrl(),
            'views' => (int) $share->views,
            'updated_at' => $share->updated_at,
        ];
    }
}
