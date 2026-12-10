<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

class McpTokenController extends Controller
{
    /**
     * Muestra el módulo dedicado de gestión de tokens MCP e instrucciones por IDE.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $tokens = $user->tokens()
            ->latest('created_at')
            ->latest('id')
            ->get()
            ->map(static fn (PersonalAccessToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'aplicacion' => $token->getAttribute('aplicacion'),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ])
            ->all();

        return Inertia::render('Tokens/Index', [
            'tokens' => $tokens,
        ]);
    }

    /**
     * Genera un nuevo Bearer Token de Sanctum para conectar Cursor o Claude Code.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            [
                'name' => ['required', 'string', 'max:80'],
                'aplicacion' => ['nullable', 'string', 'max:80'],
            ],
            [
                'name.required' => 'Asigna un nombre identificador al token (ej. cursor-frontend).',
            ]
        );

        $user = $request->user();
        abort_if($user === null, 401);

        $token = $user->createToken(trim($validated['name']), ['*']);
        $aplicacion = isset($validated['aplicacion']) ? trim($validated['aplicacion']) : '';

        if ($aplicacion !== '') {
            $token->accessToken->forceFill(['aplicacion' => $aplicacion])->save();
        }

        return back()
            ->with('success', "Token MCP '{$validated['name']}' creado correctamente.")
            ->with('new_token', $token->plainTextToken);
    }

    /**
     * Revoca un token MCP perteneciente al usuario autenticado.
     */
    public function destroy(Request $request, int $tokenId): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $user->tokens()->whereKey($tokenId)->delete();

        return back()->with('success', 'El token de acceso MCP fue revocado.');
    }
}
