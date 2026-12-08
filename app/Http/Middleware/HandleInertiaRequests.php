<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * Plantilla Blade raíz cargada en la primera visita Inertia.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determina la versión actual de los assets compilados.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define las propiedades compartidas globalmente con todas las vistas React.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $roles = $user !== null ? $user->getRoleNames()->values()->all() : [];

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user !== null ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $roles,
                    'primary_role' => $roles[0] ?? 'usuario',
                    'is_admin' => $user->isAdmin(),
                ] : null,
            ],
            'flash' => [
                'success' => fn (): ?string => $request->session()->get('success'),
                'error' => fn (): ?string => $request->session()->get('error'),
                'new_token' => fn (): ?string => $request->session()->get('new_token'),
            ],
            'ssot_meta' => [
                'mcp_endpoint' => url('/mcp/ssot'),
                'git_enabled' => (bool) config('ssot.git.enabled', false),
                'git_branch' => (string) config('ssot.git.branch', 'main'),
            ],
        ];
    }
}
