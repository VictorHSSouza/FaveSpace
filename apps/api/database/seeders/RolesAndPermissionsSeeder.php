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
            'challenges.manage',
            'descriptions.manage',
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

        $admin->syncPermissions($permissions);

        $editor->syncPermissions([
            'anime.view',
            'anime.import',

            'character.view',
            'character.import',
        ]);

        $user->syncPermissions([
            'anime.view',
            'character.view',
        ]);
    }
}
