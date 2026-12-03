<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Repassa imagens dos CDNs do catálogo pelo próprio domínio, para o site poder desenhá-las
 * num canvas (o CDN do AniList não manda CORS). Só HTTPS, só os hosts configurados, sem
 * seguir redirecionamentos, só imagens e até 5 MB.
 */
class ImageProxyController extends Controller
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    public function show(Request $request): Response
    {
        $url = $request->validate(['url' => ['required', 'string', 'max:500', 'url:https']])['url'];
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
        abort_unless(in_array($host, config('services.anime.image_hosts', []), true), 422, 'Host de imagem não permitido.');
        abort_if(parse_url($url, PHP_URL_PORT) !== null || parse_url($url, PHP_URL_USER) !== null, 422, 'Endereço de imagem inválido.');

        try {
            $upstream = Http::timeout(8)->withOptions(['allow_redirects' => false])->get($url);
        } catch (ConnectionException) {
            abort(502, 'Não foi possível buscar a imagem.');
        }
        $type = Str::before((string) $upstream->header('Content-Type'), ';');
        abort_unless($upstream->successful() && Str::startsWith($type, 'image/') && $type !== 'image/svg+xml', 502, 'A origem não devolveu uma imagem.');
        $body = $upstream->body();
        abort_if(strlen($body) > self::MAX_BYTES, 502, 'Imagem grande demais.');

        return response($body, 200, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
