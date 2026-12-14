<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Fonte do catálogo em uso, para o site mostrar o crédito que cada uma exige. */
class CatalogSourceController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => ['source' => (string) config('services.anime.provider')]])
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
