<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('renders the login page for guests', function (): void {
    $response = $this->get('/login');

    $response->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/Login'));
});

it('authenticates a valid user and redirects to the dashboard', function (): void {
    $user = User::factory()->create([
        'email' => 'dev@ssot.local',
        'password' => 'secret1234',
    ]);

    $response = $this->post('/login', [
        'email' => 'dev@ssot.local',
        'password' => 'secret1234',
    ]);

    $response->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

it('rejects invalid credentials and keeps the user unauthenticated', function (): void {
    User::factory()->create([
        'email' => 'dev@ssot.local',
        'password' => 'secret1234',
    ]);

    $response = $this->from('/login')->post('/login', [
        'email' => 'dev@ssot.local',
        'password' => 'wrong-password',
    ]);

    $response->assertRedirect('/login')
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('logs out an authenticated user and redirects to login', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $response->assertRedirect('/login');
    $this->assertGuest();
});

it('redirects unauthenticated visitors from dashboard to login', function (): void {
    $response = $this->get('/dashboard');

    $response->assertRedirect('/login');
});
