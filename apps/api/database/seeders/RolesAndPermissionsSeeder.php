<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'anime.view',
            'anime.import',

            'character.view',
            'character.import',

            'users.view',
            'users.manage',
            'character.quotes.manage',
            'character.nicknames.manage',
            'challenges.manage',
            'descriptions.manage',
            'roles.manage',
            // Ficha da conta com IP, e-mail e histórico de acessos: só admin.
            'accounts.access',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
            ]);
        }

        $admin = Role::firstOrCreate([
            'name' => 'admin',
        ]);

        $editor = Role::firstOrCreate([
            'name' => 'editor',
        ]);

        $user = Role::firstOrCreate([
            'name' => 'user',
        ]);

        $moderator = Role::firstOrCreate([
            'name' => 'moderator',
        ]);

        $admin->syncPermissions($permissions);

        $editor->syncPermissions([
            'anime.view',
            'anime.import',

            'character.view',
            'character.import',
            'character.nicknames.manage',
        ]);

        // Denúncias, suspensões e desafios. Não mexe no catálogo, nas citações, nas sinopses nem nos
        // papéis, e não vê IPs nem e-mails.
        $moderator->syncPermissions([
            'anime.view',
            'character.view',
            'users.view',
            'users.manage',
            'challenges.manage',
        ]);

        $user->syncPermissions([
            'anime.view',
            'character.view',
        ]);
    }
}
