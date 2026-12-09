<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('preserva https en redirect intended tras iniciar sesión detrás de Cloudflare Flexible y Traefik', function () {
    $user = User::factory()->create([
        'email' => 'ana@ejemplo.com',
        'password' => Hash::make('ClaveSegura123!'),
    ]);

    $proxyHeaders = [
        'Host' => 'mcp-docs.tituzplay.com',
        'X-Forwarded-Proto' => 'http',
        'X-Forwarded-Port' => '80',
        'CF-Visitor' => '{"scheme":"https"}',
    ];

    // 1. Invitado intenta entrar a /tokens: Laravel guarda url.intended
    $guestResponse = $this->withHeaders($proxyHeaders)
        ->get('http://mcp-docs.tituzplay.com/tokens');

    $guestResponse->assertRedirect();

    // 2. Inicia sesión: redirect()->intended() debe apuntar a https:// (sin Mixed Content)
    $loginResponse = $this->withHeaders($proxyHeaders)
        ->post('http://mcp-docs.tituzplay.com/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'ClaveSegura123!',
        ]);

    $loginResponse->assertRedirect('https://mcp-docs.tituzplay.com/tokens');
});

it('marca la cookie XSRF-TOKEN como Secure cuando CF-Visitor indica https', function () {
    $response = $this->withHeaders([
        'Host' => 'mcp-docs.tituzplay.com',
        'X-Forwarded-Proto' => 'http',
        'X-Forwarded-Port' => '80',
        'CF-Visitor' => '{"scheme":"https"}',
    ])->get('http://mcp-docs.tituzplay.com/login');

    $response->assertOk();

    $xsrfCookie = collect($response->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === 'XSRF-TOKEN');

    expect($xsrfCookie)->not->toBeNull();
    expect($xsrfCookie->isSecure())->toBeTrue();
});

it('mantiene operativo el healthcheck local en http://127.0.0.1/up sin redirección', function () {
    config()->set('app.url', 'https://mcp-docs.tituzplay.com');

    $this->withHeaders(['Host' => '127.0.0.1'])
        ->get('http://127.0.0.1/up')
        ->assertOk();
});
