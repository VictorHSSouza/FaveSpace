<?php

namespace App\Console\Commands;

use App\Models\AccountExport;
use App\Models\User;
use App\Services\AccountPurger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Prepara uma cópia do banco para levar uma só conta a outro servidor: apaga as outras contas,
 * as sessões, as filas e a senha da que fica. O catálogo continua. Não mexe em arquivos: lista os
 * da conta que fica, para copiá-los à parte. Só roda num banco cujo nome termina em "_copia".
 */
class KeepOnlyAccount extends Command
{
    protected $signature = 'accounts:keep-only
        {email : E-mail da conta que fica}
        {--database= : Nome do banco, repetido para confirmar (precisa terminar em "_copia")}';

    protected $description = 'Delete every account but one in a database copy, to seed another server';

    /** Tabelas sem dono que não devem ir para o outro servidor. */
    private const TRANSIENT_TABLES = ['jobs', 'failed_jobs', 'job_batches', 'password_reset_tokens', 'cache', 'cache_locks'];

    public function handle(AccountPurger $purger): int
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if ($this->option('database') !== $database || ! str_ends_with($database, '_copia')) {
            $this->error("Recusado: o banco é \"{$database}\". Rode numa cópia com nome terminado em \"_copia\" e repita o nome em --database.");

            return self::FAILURE;
        }

        $kept = User::where('email', Str::lower((string) $this->argument('email')))->first();
        if (! $kept) {
            $this->error('Nenhuma conta com esse e-mail.');

            return self::FAILURE;
        }

        $deleted = 0;
        User::whereKeyNot($kept->id)->orderBy('id')->each(function (User $user) use ($purger, &$deleted): void {
            $purger->purge($user, deleteFiles: false);
            $deleted++;
        });

        DB::transaction(function () use ($kept): void {
            foreach (self::TRANSIENT_TABLES as $table) {
                DB::table($table)->delete();
            }
            DB::table(config('session.table', 'sessions'))->delete();
            $kept->tokens()->delete();
            // Os arquivos de "baixar meus dados" não vão junto.
            AccountExport::where('user_id', $kept->id)->delete();
            // A senha fica no servidor antigo; no novo, a pessoa cria outra por "esqueci a senha".
            $kept->forceFill(['password' => Hash::make(Str::password(64)), 'remember_token' => null])->save();
        });

        $this->info("Ficou a conta {$kept->id}; {$deleted} outras apagadas.");
        foreach ($purger->files($kept) as $file) {
            $this->line("arquivo: {$file}");
        }

        return self::SUCCESS;
    }
}
