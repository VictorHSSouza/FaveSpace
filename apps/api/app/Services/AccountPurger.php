<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Apaga uma conta de vez: as linhas saem pelas chaves estrangeiras; o resto, daqui. */
class AccountPurger
{
    /** Caminhos, no disco local, dos arquivos que só a conta usa: foto de perfil e imagens de tier. */
    public function files(User $user): array
    {
        $avatar = (string) DB::table('users')->where('id', $user->id)->value('avatar');

        return array_values(array_filter([
            ...DB::table('tier_shares')->where('user_id', $user->id)->pluck('image_path')->all(),
            ...(str_starts_with($avatar, Avatars::DIRECTORY.'/') ? [$avatar] : []),
        ]));
    }

    /** Com $deleteFiles falso, os arquivos ficam no disco (o banco é uma cópia, não o do site). */
    public function purge(User $user, bool $deleteFiles = true): void
    {
        $files = $this->files($user);
        DB::transaction(function () use ($user): void {
            // Sem chave estrangeira: avisos e acessos não saem sozinhos.
            $user->notifications()->delete();
            $user->tokens()->delete();
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            $user->delete();
            // A conversa fica para quem continua; sem ninguém dos dois lados, sai.
            DB::table('conversations')->whereNull('user_low_id')->whereNull('user_high_id')->delete();
        });

        if ($deleteFiles) {
            $disk = Storage::disk('local');
            $disk->delete($files);
            $disk->deleteDirectory(AccountExporter::DIRECTORY."/{$user->id}");
        }
    }
}
