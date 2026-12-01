<?php

// Executado por preview-import.ts: inicializa a API (PREVIEW_API_DIR) com o ambiente do preview.
require getenv('PREVIEW_API_DIR').'/vendor/autoload.php';
$app = require getenv('PREVIEW_API_DIR').'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$animes = $app->make(App\Services\AnimeService::class);
$characters = $app->make(App\Services\CharacterService::class);
$failed = false;

// A busca do provider devolve null tanto para "não existe" quanto para erro/limite de
// requisições (429), então uma busca vazia espera e tenta de novo antes de desistir.
$search = function (string $title) use ($animes) {
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        if ($data = $animes->search($title)) {
            return $data;
        }
        if ($attempt < 3) {
            echo "… {$title}: sem resposta, tentando de novo em 30 s
";
            sleep(30);
        }
    }

    return null;
};

foreach (json_decode((string) getenv('PREVIEW_IMPORT_TITLES'), true) as $title) {
    try {
        $data = $search($title);
        if (! $data) {
            echo "✗ {$title}: não encontrado
";
            $failed = true;

            continue;
        }
        $anime = $animes->upsertAnime($data);
        $count = $characters->importCharacters($anime->external_id);
        echo "✓ {$anime->title}: {$count} personagens
";
    } catch (Throwable $e) {
        echo "✗ {$title}: {$e->getMessage()}
";
        $failed = true;
    }
    sleep(4); // respeita o limite de requisições do provider
}

exit($failed ? 1 : 0);
