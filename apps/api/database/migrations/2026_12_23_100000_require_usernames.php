<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Todo perfil tem nome de usuário. Recusa rodar enquanto houver conta sem um, em vez de inventar
 * nomes: essas contas escolhem o delas no próximo acesso, e só depois a migration roda.
 */
return new class extends Migration
{
    public function up(): void
    {
        $missing = DB::table('users')->whereNull('username')->count();
        if ($missing > 0) {
            throw new RuntimeException("{$missing} account(s) have no username yet. Each one picks it at the next sign-in; run this migration after that.");
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users ALTER COLUMN username SET NOT NULL');

            return;
        }
        // SQLite só muda a coluna recriando a tabela, o que quebra os gatilhos que apontam para ela.
        foreach (['INSERT', 'UPDATE OF username'] as $event) {
            $name = 'users_username_required_'.strtolower(strtok($event, ' '));
            DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON users WHEN NEW.username IS NULL BEGIN SELECT RAISE(ABORT, 'NOT NULL constraint failed: users.username'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users ALTER COLUMN username DROP NOT NULL');

            return;
        }
        DB::unprepared('DROP TRIGGER IF EXISTS users_username_required_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS users_username_required_update');
    }
};
