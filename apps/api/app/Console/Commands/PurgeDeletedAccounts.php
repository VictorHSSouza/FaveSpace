<?php

namespace App\Console\Commands;

use App\Models\AccountExport;
use App\Models\User;
use App\Services\AccountExporter;
use App\Services\Avatars;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Apaga de vez as contas com exclusão pedida há mais de User::DELETION_GRACE_DAYS dias, com os
 * arquivos delas, e limpa os arquivos de "baixar meus dados" que já venceram.
 */
class PurgeDeletedAccounts extends Command
{
    protected $signature = 'accounts:purge-deleted';

    protected $description = 'Delete accounts whose deletion grace period ended and expired data exports';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $deleted = 0;
        User::pendingDeletion()->where('deletion_requested_at', '<=', now()->subDays(User::DELETION_GRACE_DAYS))
            ->orderBy('id')->each(function (User $user) use ($disk, &$deleted): void {
                $files = array_filter([
                    ...DB::table('tier_shares')->where('user_id', $user->id)->pluck('image_path')->all(),
                    ...(str_starts_with((string) ($avatar = DB::table('users')->where('id', $user->id)->value('avatar')), Avatars::DIRECTORY.'/') ? [$avatar] : []),
                ]);
                DB::transaction(function () use ($user): void {
                    // Sem chave estrangeira: avisos e acessos não saem sozinhos.
                    $user->notifications()->delete();
                    $user->tokens()->delete();
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                    $user->delete();
                    // A conversa fica para quem continua; sem ninguém dos dois lados, sai.
                    DB::table('conversations')->whereNull('user_low_id')->whereNull('user_high_id')->delete();
                });
                $disk->delete($files);
                $disk->deleteDirectory(AccountExporter::DIRECTORY."/{$user->id}");
                $deleted++;
            });

        $expired = 0;
        AccountExport::where('status', AccountExport::READY)->where('expires_at', '<=', now())->orderBy('id')
            ->each(function (AccountExport $export) use ($disk, &$expired): void {
                $disk->delete($export->path);
                $export->forceFill(['status' => AccountExport::EXPIRED, 'path' => null])->save();
                $expired++;
            });

        $this->info("Deleted {$deleted} accounts and {$expired} expired exports.");

        return self::SUCCESS;
    }
}
