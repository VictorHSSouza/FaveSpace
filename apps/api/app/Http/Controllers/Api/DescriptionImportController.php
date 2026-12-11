<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DescriptionImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Moderação: importação em lote de descrições revisadas (prévia com `dry_run` e confirmação).
 * Os itens inválidos ou não encontrados voltam no relatório sem impedir os demais.
 */
class DescriptionImportController extends Controller
{
    public const MAX_ITEMS = 200;

    public function store(Request $request, DescriptionImporter $importer): JsonResponse
    {
        abort_unless($request->user()->can('descriptions.manage'), 403);
        $data = $request->validate([
            'dry_run' => ['required', 'boolean'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_ITEMS],
        ]);

        return response()->json([
            'data' => $importer->import($data['items'], $request->user(), (bool) $data['dry_run']),
        ]);
    }
}
