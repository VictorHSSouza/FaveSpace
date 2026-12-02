<?php

namespace App\Http\Controllers;

use App\Models\TierShare;
use Illuminate\Http\Response;

/**
 * Página mínima com as tags Open Graph/Twitter de uma tier list compartilhada. Robôs do
 * WhatsApp, X e afins leem a prévia daqui; pessoas são levadas na hora para o site.
 */
class TierSharePageController extends Controller
{
    public function __invoke(string $token): Response
    {
        $share = TierShare::live()->with('user:id,name,username')->where('token', $token)->firstOrFail();
        $name = $share->user->name;

        return response()->view('tier-share', [
            'title' => "Tier list de {$share->categoryLabel()} de {$name} · FaveSpace",
            'description' => "Veja como {$name} rankeou seus {$share->categoryLabel()} do S ao F — e monte a sua no FaveSpace.",
            'image' => $share->imageUrl(),
            'url' => $share->shareUrl(),
            'target' => $share->appUrl(),
        ])->header('Cache-Control', 'public, max-age=300');
    }
}
