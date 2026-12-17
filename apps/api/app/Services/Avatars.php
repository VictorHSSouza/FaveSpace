<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fotos de perfil enviadas pelo site. O recorte e a redução acontecem no navegador; aqui só se
 * confere e se guarda o quadrado pronto no disco `local`, em `avatars/{token}.{ext}`, com um token
 * novo a cada troca (assim o endereço pode ficar em cache para sempre). A coluna `users.avatar`
 * guarda esse caminho, e o endereço completo é montado na resposta: trocar de domínio não exige
 * mexer no banco. Links externos antigos continuam valendo até a pessoa trocar ou remover a foto.
 */
class Avatars
{
    public const DIRECTORY = 'avatars';

    /** Lado do quadrado que o site envia. */
    public const SIZE = 512;

    /** Nome do arquivo na rota pública: token e extensão. */
    public const FILE_PATTERN = '[A-Za-z0-9]{40}\.(webp|jpg|png)';

    /** O endereço para mostrar a foto: o da rota pública para as guardadas aqui, o próprio link para as antigas. */
    public static function url(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }

        return str_starts_with($stored, self::DIRECTORY.'/')
            ? route('avatars.show', ['file' => basename($stored)])
            : $stored;
    }

    /** Guarda a foto nova e apaga a anterior, se era um arquivo daqui. Devolve o endereço novo. */
    public function store(User $user, UploadedFile $image): string
    {
        $extension = match ($image->guessExtension()) {
            'webp' => 'webp',
            'jpg', 'jpeg' => 'jpg',
            default => 'png',
        };
        $path = $image->storeAs(self::DIRECTORY, Str::random(40).".{$extension}", 'local');
        $previous = DB::transaction(function () use ($user, $path): ?string {
            // toBase: o caminho guardado, sem passar pelo endereço que o modelo monta.
            $current = User::whereKey($user->id)->lockForUpdate()->toBase()->value('avatar');
            User::whereKey($user->id)->update(['avatar' => $path]);

            return $current;
        });
        $user->setRawAttributes(['avatar' => $path] + $user->getAttributes(), true);
        $this->deleteFile($previous);

        return self::url($path);
    }

    /** Volta para a inicial: limpa a coluna e apaga o arquivo. */
    public function remove(User $user): void
    {
        $previous = DB::transaction(function () use ($user): ?string {
            $current = User::whereKey($user->id)->lockForUpdate()->toBase()->value('avatar');
            User::whereKey($user->id)->update(['avatar' => null]);

            return $current;
        });
        $user->setRawAttributes(['avatar' => null] + $user->getAttributes(), true);
        $this->deleteFile($previous);
    }

    private function deleteFile(?string $stored): void
    {
        if ($stored !== null && str_starts_with($stored, self::DIRECTORY.'/')) {
            Storage::disk('local')->delete($stored);
        }
    }
}
