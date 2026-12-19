<?php

namespace App\Console\Commands;

use App\Models\User;
use App\ProfileVisibility;
use App\Services\TierService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Cria a conta oficial do site (`favespace`), com o papel de admin. O nome é reservado, então só
 * este comando o usa. A senha ninguém conhece: o comando manda o link de "definir senha" ao e-mail.
 */
class CreateAdminAccount extends Command
{
    protected $signature = 'users:create-admin {email : E-mail da conta oficial, que precisa receber mensagens}';

    protected $description = 'Create the official FaveSpace admin account and e-mail a link to set its password';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error('E-mail inválido.');

            return self::FAILURE;
        }
        if (User::whereRaw('lower(username) = ?', [User::OFFICIAL_USERNAME])->exists()) {
            $this->error('A conta '.User::OFFICIAL_USERNAME.' já existe. Para mudar papéis, use users:role.');

            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('Já existe uma conta com esse e-mail.');

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($email): User {
            $user = User::create([
                'name' => 'FaveSpace', 'email' => $email, 'password' => Hash::make(Str::password(64)),
                'username' => User::OFFICIAL_USERNAME, 'visibility' => ProfileVisibility::Private->value,
            ]);
            // Sem confirmação de e-mail nem escolha inicial de animes: é a conta da equipe.
            $user->forceFill(['email_verified_at' => now(), 'onboarded_at' => now()])->save();
            $user->assignRole('admin');
            $user->acceptTerms();
            foreach (['franchise', 'anime', 'character'] as $category) {
                TierService::ensure($user->id, $category);
            }

            return $user;
        });

        $status = Password::sendResetLink(['email' => $user->email]);
        $this->info('Conta '.User::OFFICIAL_USERNAME." criada (id {$user->id}), com o papel de admin.");
        if ($status !== Password::RESET_LINK_SENT) {
            $this->warn('O link para definir a senha não foi enviado ('.$status.'). Use "esqueci a senha" no site.');

            return self::SUCCESS;
        }
        $this->line('O link para definir a senha foi enviado ao e-mail. Ele vale por '.config('auth.passwords.users.expire').' minutos.');

        return self::SUCCESS;
    }
}
