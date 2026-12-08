<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndAdminSeeder extends Seeder
{
    /**
     * Crea los roles base (administrador, usuario) y el usuario administrador inicial.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $adminRole = Role::findOrCreate(RolUsuario::Administrador->value, 'web');
        Role::findOrCreate(RolUsuario::Usuario->value, 'web');

        $adminEmail = (string) config('ssot.admin.email', 'admin@ssot.local');
        $adminName = (string) config('ssot.admin.name', 'Administrador SSOT');
        $adminPassword = (string) config('ssot.admin.password', 'password');

        $admin = User::query()->firstOrCreate(
            ['email' => $adminEmail],
            [
                'name' => $adminName,
                'password' => $adminPassword,
                'email_verified_at' => now(),
            ]
        );

        $admin->syncRoles([$adminRole]);
    }
}
