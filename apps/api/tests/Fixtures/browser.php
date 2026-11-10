<?php

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\User;
use App\Services\FranchiseListService;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dotenv\Dotenv;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/../../vendor/autoload.php';
try {
    $root = realpath(__DIR__.'/../..');
    $local = Dotenv::createArrayBacked($root)->safeLoad();
    $environment = getenv('APP_ENV') ?: ($local['APP_ENV'] ?? 'production');
    if (getenv('FAVESPACE_E2E') !== '1' || ! in_array($environment, ['local', 'testing'], true)) {
        throw new RuntimeException('Browser fixtures require an explicit local/test invocation.');
    }
    if (is_file($root.'/bootstrap/cache/config.php')) {
        throw new RuntimeException('Clear cached configuration before running browser fixtures.');
    }
    $database = $root.'/database/browser-tests.sqlite';
    foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => 'null', 'CACHE_STORE' => 'database', 'DB_CACHE_CONNECTION' => 'sqlite', 'DB_CACHE_LOCK_CONNECTION' => 'sqlite'] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
    foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
        if (is_file($database.$suffix)) {
            unlink($database.$suffix);
        }
    }
    touch($database);
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
    Artisan::call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--no-interaction' => true]);
    Artisan::call('db:seed', ['--class' => AnimeListStatusSeeder::class, '--no-interaction' => true]);
    $users = [];
    foreach (['author', 'reader', 'admin'] as $role) {
        $user = User::factory()->create(['name' => 'Browser '.ucfirst($role), 'email' => $role.'@favespace.test', 'password' => 'BrowserPassword123!', 'username' => 'browser_'.$role]);
        $user->assignRole($role === 'admin' ? 'admin' : 'user');
        $users[$role] = $user;
    }
    $animes = [];
    foreach (['Cowboy Bebop', 'Frieren', 'Fullmetal Alchemist', 'Mob Psycho 100', 'Violet Evergarden', 'Vinland Saga'] as $index => $title) {
        $animes[] = Anime::create(['source' => config('services.anime.provider'), 'external_id' => 900100 + $index, 'title' => $title, 'synopsis' => 'Sinopse de demonstração exclusiva dos testes de navegador.', 'type' => 'TV', 'episodes' => 24, 'score' => 9 - $index / 10, 'popularity' => 100 + $index, 'season_year' => 2020 + $index, 'is_adult' => false]);
    }
    $list = app(FranchiseListService::class)->create(['franchise_id' => $animes[0]->franchise_id, 'status_id' => AnimeListStatus::where('status', 'Watching')->value('id'), 'is_public' => true, 'score' => 9, 'review' => 'Uma história incrível. <script>window.injected = true</script>'], $users['author']->id);
    $users['reader']->following()->attach($users['author']->id);
    echo json_encode(['anime_id' => $animes[0]->id, 'new_anime_id' => $animes[1]->id, 'franchise_id' => $animes[0]->franchise_id, 'list_id' => $list->id, 'review_id' => $list->reviews()->first()->id, 'author_id' => $users['author']->id, 'reader_id' => $users['reader']->id]);

} catch (Throwable $exception) {
    fwrite(STDERR, 'Browser fixture setup failed: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
