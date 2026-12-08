<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;

uses(LazilyRefreshDatabase::class);

it('issues a sanctum bearer token for the default configured admin user when email is omitted', function (): void {
    config()->set('ssot.admin.email', 'admin@ssot.local');
    User::factory()->create([
        'email' => 'admin@ssot.local',
    ]);

    $this->artisan('mcp:create-token', [
        'name' => 'cursor-frontend',
    ])
        ->expectsOutputToContain('Token de acceso MCP generado exitosamente.')
        ->expectsOutputToContain('Authorization: Bearer ')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(1);
    expect(PersonalAccessToken::query()->where('name', 'cursor-frontend')->exists())->toBeTrue();
});

it('fails without creating a ghost user when the target email does not exist', function (): void {
    $this->artisan('mcp:create-token', [
        'name' => 'cursor-frontend',
        '--email' => 'inexistente@ssot.local',
    ])
        ->expectsOutputToContain("No existe ningún usuario registrado con el correo 'inexistente@ssot.local'.")
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('issues a token for an existing user with custom abilities', function (): void {
    $user = User::factory()->create([
        'email' => 'arquitecto@empresa.dev',
    ]);

    $this->artisan('mcp:create-token', [
        'name' => 'claude-backend',
        '--email' => 'arquitecto@empresa.dev',
        '--abilities' => ['ssot:read', 'ssot:write'],
    ])->assertSuccessful();

    $token = $user->tokens()->where('name', 'claude-backend')->first();

    expect($token)->not->toBeNull();
    expect($token?->abilities)->toBe(['ssot:read', 'ssot:write']);
    expect(User::query()->count())->toBe(1);
});

it('rejects an invalid email option and creates no token', function (): void {
    $this->artisan('mcp:create-token', [
        'name' => 'cliente-invalido',
        '--email' => 'correo-no-valido',
    ])->assertFailed();

    expect(PersonalAccessToken::query()->count())->toBe(0);
});
