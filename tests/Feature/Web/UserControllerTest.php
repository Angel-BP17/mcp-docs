<?php

declare(strict_types=1);

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Role;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    Role::findOrCreate(RolUsuario::Administrador->value, 'web');
    Role::findOrCreate(RolUsuario::Usuario->value, 'web');
});

it('forbids non-admin users from accessing any user management route', function (): void {
    $regularUser = User::factory()->create();
    $regularUser->assignRole(RolUsuario::Usuario->value);

    $otherUser = User::factory()->create();

    $this->actingAs($regularUser)->get('/usuarios')->assertForbidden();
    $this->actingAs($regularUser)->get('/usuarios/create')->assertForbidden();
    $this->actingAs($regularUser)->post('/usuarios', [
        'name' => 'Otro',
        'email' => 'otro@ssot.local',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => RolUsuario::Usuario->value,
    ])->assertForbidden();
    $this->actingAs($regularUser)->get("/usuarios/{$otherUser->id}/edit")->assertForbidden();
    $this->actingAs($regularUser)->put("/usuarios/{$otherUser->id}", [
        'name' => 'Hack',
        'email' => $otherUser->email,
        'role' => RolUsuario::Administrador->value,
    ])->assertForbidden();
    $this->actingAs($regularUser)->delete("/usuarios/{$otherUser->id}")->assertForbidden();
});

it('allows administrators to create update and delete users and prevents self-deletion', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(RolUsuario::Administrador->value);

    $this->actingAs($admin)->get('/usuarios')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Usuarios/Index'));

    $storeResponse = $this->actingAs($admin)->post('/usuarios', [
        'name' => 'Desarrollador Web',
        'email' => 'devweb@ssot.local',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => RolUsuario::Usuario->value,
    ]);

    $storeResponse->assertRedirect('/usuarios');

    $created = User::query()->where('email', 'devweb@ssot.local')->firstOrFail();
    expect($created->hasRole(RolUsuario::Usuario->value))->toBeTrue();

    $updateResponse = $this->actingAs($admin)->put("/usuarios/{$created->id}", [
        'name' => 'Líder Técnico',
        'email' => 'devweb@ssot.local',
        'password' => '',
        'password_confirmation' => '',
        'role' => RolUsuario::Administrador->value,
    ]);

    $updateResponse->assertRedirect('/usuarios');
    expect($created->fresh()->isAdmin())->toBeTrue();

    $selfDeleteResponse = $this->actingAs($admin)->delete("/usuarios/{$admin->id}");
    $selfDeleteResponse->assertRedirect()
        ->assertSessionHas('error');
    expect(User::query()->whereKey($admin->id)->exists())->toBeTrue();

    $deleteOtherResponse = $this->actingAs($admin)->delete("/usuarios/{$created->id}");
    $deleteOtherResponse->assertRedirect('/usuarios');
    expect(User::query()->whereKey($created->id)->exists())->toBeFalse();
});
