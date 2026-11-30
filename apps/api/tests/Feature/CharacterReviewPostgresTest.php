<?php

namespace Tests\Feature;

use Dotenv\Dotenv;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CharacterReviewPostgresTest extends CharacterReviewTest
{
    public function refreshDatabase(): void
    {
        if (getenv('FAVESPACE_TEST_POSTGRES') !== '1') {
            $this->markTestSkipped('Enable isolated local PostgreSQL filter tests.');
        }
        $local = Dotenv::createArrayBacked(base_path())->safeLoad();
        if (($local['DB_CONNECTION'] ?? null) !== 'pgsql' || ! in_array($local['DB_HOST'] ?? '', ['localhost', '127.0.0.1', '::1'], true)) {
            $this->markTestSkipped('Only local PostgreSQL is allowed.');
        }
        $previous = DB::getDefaultConnection();
        $schema = 'favespace_tier_'.Str::lower(Str::random(12));
        $name = 'search_filters_pg';
        config(['database.connections.'.$name => array_merge(config('database.connections.pgsql'), [
            'url' => null, 'host' => $local['DB_HOST'], 'port' => $local['DB_PORT'] ?? 5432,
            'database' => $local['DB_DATABASE'], 'username' => $local['DB_USERNAME'], 'password' => $local['DB_PASSWORD'] ?? '', 'search_path' => $schema,
        ])]);
        DB::setDefaultConnection($name);
        $db = DB::connection();
        $db->statement('CREATE SCHEMA "'.$schema.'"');
        $this->beforeApplicationDestroyed(function () use ($db, $schema, $previous, $name): void {
            while ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            DB::setDefaultConnection($previous);
            $db->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            DB::purge($name);
        });
        $this->assertSame(0, Artisan::call('migrate', ['--database' => $name, '--force' => true, '--no-interaction' => true]), Artisan::output());
    }
}
