<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

it('renders the dashboard with stats and allows issuing and revoking mcp tokens', function (): void {
    Storage::fake('ssot');
    $user = User::factory()->create();

    $dashboardResponse = $this->actingAs($user)->get('/dashboard');

    $dashboardResponse->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->has('stats')
            ->has('tokens')
        );

    $createTokenResponse = $this->actingAs($user)->post('/dashboard/tokens', [
        'name' => 'cursor-laptop',
    ]);

    $createTokenResponse->assertRedirect()
        ->assertSessionHas('new_token');

    $token = $user->tokens()->where('name', 'cursor-laptop')->first();
    expect($token)->not->toBeNull();

    $revokeResponse = $this->actingAs($user)->delete("/dashboard/tokens/{$token->id}");

    $revokeResponse->assertRedirect();
    expect($user->tokens()->count())->toBe(0);
});
