<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class McpTokenController extends Controller
{
    /**
     * Genera un nuevo Bearer Token de Sanctum para conectar Cursor o Claude Code.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            [
                'name' => ['required', 'string', 'max:80'],
            ],
            [
                'name.required' => 'Asigna un nombre identificador al token (ej. cursor-frontend).',
            ]
        );

        $user = $request->user();
        abort_if($user === null, 401);

        $token = $user->createToken(trim($validated['name']), ['*']);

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
