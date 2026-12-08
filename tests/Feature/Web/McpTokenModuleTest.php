<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('redirige invitados al intentar acceder al módulo de tokens', function () {
    $this->get(route('mcp-tokens.index'))
        ->assertRedirect(route('login'));
});

it('redirige a verificación si el usuario no ha confirmado su correo', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('mcp-tokens.index'))
        ->assertRedirect(route('verification.notice'));
});

it('muestra el módulo de tokens con los tokens del usuario autenticado', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $user->createToken('antigravity-local');
    $otherUser->createToken('token-ajeno');

    $this->actingAs($user)
        ->get(route('mcp-tokens.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Tokens/Index')
            ->has('tokens', 1)
            ->where('tokens.0.name', 'antigravity-local')
        );
});

it('permite emitir y revocar tokens propios sin afectar los de otros usuarios', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $otherToken = $otherUser->createToken('token-ajeno');

    $createResponse = $this->actingAs($user)
        ->from(route('mcp-tokens.index'))
        ->post(route('mcp-tokens.store'), [
            'name' => 'cursor-workspace',
        ]);

    $createResponse->assertRedirect(route('mcp-tokens.index'));
    $createResponse->assertSessionHas('new_token');

    $ownToken = $user->tokens()->where('name', 'cursor-workspace')->first();
    expect($ownToken)->not->toBeNull();

    // No puede revocar el token de otro usuario
    $this->actingAs($user)
        ->delete(route('mcp-tokens.destroy', $otherToken->accessToken->id))
        ->assertRedirect();

    expect($otherUser->tokens()->count())->toBe(1);

    // Sí puede revocar su propio token
    $this->actingAs($user)
        ->delete(route('mcp-tokens.destroy', $ownToken->id))
        ->assertRedirect();

    expect($user->tokens()->count())->toBe(0);
});
