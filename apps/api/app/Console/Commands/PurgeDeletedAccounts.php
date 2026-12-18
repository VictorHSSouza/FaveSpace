<?php

namespace App\Console\Commands;

use App\Models\AccountExport;
use App\Models\User;
use App\Services\AccountPurger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Apaga de vez as contas com exclusão pedida há mais de User::DELETION_GRACE_DAYS dias, com os
 * arquivos delas, e limpa os arquivos de "baixar meus dados" que já venceram.
 */
class PurgeDeletedAccounts extends Command
{
    protected $signature = 'accounts:purge-deleted';

    protected $description = 'Delete accounts whose deletion grace period ended and expired data exports';

    public function handle(AccountPurger $purger): int
    {
        $disk = Storage::disk('local');
        $deleted = 0;
        User::pendingDeletion()->where('deletion_requested_at', '<=', now()->subDays(User::DELETION_GRACE_DAYS))
            ->orderBy('id')->each(function (User $user) use ($purger, &$deleted): void {
                $purger->purge($user);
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
