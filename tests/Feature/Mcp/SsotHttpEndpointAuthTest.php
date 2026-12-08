<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('returns 401 when requesting /mcp/ssot without a bearer token', function (): void {
    $payload = [
        'jsonrpc' => '2.0',
        'id' => 'req-1',
        'method' => 'tools/list',
    ];

    $response = $this->postJson('/mcp/ssot', $payload);

    $response->assertUnauthorized();
});

it('returns 401 when requesting /mcp/ssot with an invalid bearer token', function (): void {
    $payload = [
        'jsonrpc' => '2.0',
        'id' => 'req-2',
        'method' => 'tools/list',
    ];

    $response = $this->withHeader('Authorization', 'Bearer token-inexistente-123')
        ->postJson('/mcp/ssot', $payload);

    $response->assertUnauthorized();
});

it('allows authenticated mcp requests with a valid sanctum bearer token', function (): void {
    $user = User::factory()->create();
    $plainTextToken = $user->createToken('cursor-e2e')->plainTextToken;

    $initializeResponse = $this->withHeaders([
        'Authorization' => 'Bearer '.$plainTextToken,
        'Accept' => 'application/json, text/event-stream',
    ])->postJson('/mcp/ssot', [
        'jsonrpc' => '2.0',
        'id' => 'init-1',
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-03-26',
            'capabilities' => (object) [],
            'clientInfo' => [
                'name' => 'pest-client',
                'version' => '1.0.0',
            ],
        ],
    ]);

    $initializeResponse
        ->assertOk()
        ->assertJsonPath('result.serverInfo.name', 'SSOT Docs Server');
});
