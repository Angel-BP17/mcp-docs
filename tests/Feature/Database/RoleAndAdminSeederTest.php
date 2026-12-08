<?php

declare(strict_types=1);

use App\Enums\RolUsuario;
use App\Models\User;
use Database\Seeders\RoleAndAdminSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Role;

uses(LazilyRefreshDatabase::class);

it('creates usuario and administrador roles and seeds the initial admin user idempotently', function (): void {
    config()->set('ssot.admin.name', 'Admin Principal');
    config()->set('ssot.admin.email', 'admin-test@ssot.local');
    config()->set('ssot.admin.password', 'super-secret-123');

    $this->seed(RoleAndAdminSeeder::class);
    $this->seed(RoleAndAdminSeeder::class);

    expect(Role::query()->where('name', RolUsuario::Administrador->value)->exists())->toBeTrue();
    expect(Role::query()->where('name', RolUsuario::Usuario->value)->exists())->toBeTrue();

    $admins = User::query()->where('email', 'admin-test@ssot.local')->get();

    expect($admins)->toHaveCount(1);
    expect($admins->first()?->isAdmin())->toBeTrue();
});
