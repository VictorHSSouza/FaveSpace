<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\StaffRoles;
use App\Services\Usernames;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/** Dá ou tira um papel da equipe pelo servidor. Pela tela, o admin só dá ou tira moderador. */
class SetUserRole extends Command
{
    protected $signature = 'users:role
        {username : Nome de usuário, com ou sem @}
        {role : admin, editor ou moderator}
        {--remove : Tira o papel em vez de dar}';

    protected $description = 'Give or remove a staff role (admin, editor or moderator)';

    public function handle(): int
    {
        $role = (string) $this->argument('role');
        if (! in_array($role, StaffRoles::ROLES, true)) {
            $this->error('Papel desconhecido. Use '.implode(', ', StaffRoles::ROLES).'.');

            return self::FAILURE;
        }
        $user = User::whereRaw('lower(username) = ?', [Usernames::normalize((string) $this->argument('username'))])->first();
        if (! $user) {
            $this->error('Nenhuma conta com esse nome de usuário.');

            return self::FAILURE;
        }

        try {
            $changed = $this->option('remove') ? StaffRoles::revoke($user, $role) : StaffRoles::grant($user, $role);
        } catch (ValidationException $exception) {
            $this->error(collect($exception->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->info(match (true) {
            ! $changed => "@{$user->username} já estava assim.",
            (bool) $this->option('remove') => "@{$user->username} deixou de ser {$role}.",
            default => "@{$user->username} agora é {$role}.",
        });

        return self::SUCCESS;
    }
}
