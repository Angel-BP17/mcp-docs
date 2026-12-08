<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\RolUsuario;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller implements HasMiddleware
{
    /**
     * Garantiza en el controlador que únicamente el rol administrador acceda al módulo.
     *
     * @return array<int, Middleware>
     */
    public static function middleware(): array
    {
        return [
            new Middleware('role:'.RolUsuario::Administrador->value),
        ];
    }

    /**
     * Lista todos los usuarios del sistema con sus roles Spatie y conteo de tokens MCP.
     */
    public function index(Request $request): Response
    {
        $search = trim($request->string('buscar')->toString());

        $usuarios = User::query()
            ->with('roles:id,name')
            ->withCount('tokens')
            ->when($search !== '', static function ($query) use ($search): void {
                $query->where(static function ($subQuery) use ($search): void {
                    $subQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->roles->first()?->name ?? RolUsuario::Usuario->value,
                'tokens_count' => $user->tokens_count,
                'created_at' => $user->created_at?->toIso8601String(),
            ])
            ->all();

        return Inertia::render('Usuarios/Index', [
            'usuarios' => $usuarios,
            'filters' => [
                'buscar' => $search,
            ],
            'rolesDisponibles' => $this->availableRolesPayload(),
        ]);
    }

    /**
     * Muestra el formulario para registrar un nuevo usuario.
     */
    public function create(): Response
    {
        return Inertia::render('Usuarios/Form', [
            'usuario' => null,
            'rolesDisponibles' => $this->availableRolesPayload(),
        ]);
    }

    /**
     * Crea un usuario y le asigna el rol seleccionado en Spatie Permission.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Role::findOrCreate($validated['role'], 'web');

        $usuario = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'email_verified_at' => now(),
        ]);

        $usuario->syncRoles([$validated['role']]);

        return redirect()
            ->route('usuarios.index')
            ->with('success', "Usuario '{$usuario->name}' registrado con rol '{$validated['role']}'.");
    }

    /**
     * Muestra el formulario de edición de usuario y rol.
     */
    public function edit(User $usuario): Response
    {
        return Inertia::render('Usuarios/Form', [
            'usuario' => [
                'id' => $usuario->id,
                'name' => $usuario->name,
                'email' => $usuario->email,
                'role' => $usuario->getRoleNames()->first() ?? RolUsuario::Usuario->value,
            ],
            'rolesDisponibles' => $this->availableRolesPayload(),
        ]);
    }

    /**
     * Actualiza datos del usuario, contraseña opcional y sincroniza su rol.
     */
    public function update(UpdateUserRequest $request, User $usuario): RedirectResponse
    {
        $validated = $request->validated();

        if (
            $request->user()?->is($usuario)
            && $validated['role'] !== RolUsuario::Administrador->value
        ) {
            return back()->withErrors([
                'role' => 'No puedes quitarte a ti mismo el rol de administrador.',
            ]);
        }

        Role::findOrCreate($validated['role'], 'web');

        $attributes = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];

        if (! empty($validated['password'])) {
            $attributes['password'] = $validated['password'];
        }

        $usuario->update($attributes);
        $usuario->syncRoles([$validated['role']]);

        return redirect()
            ->route('usuarios.index')
            ->with('success', "Usuario '{$usuario->name}' actualizado correctamente.");
    }

    /**
     * Elimina un usuario impidiendo la autoeliminación del administrador activo.
     */
    public function destroy(Request $request, User $usuario): RedirectResponse
    {
        if ($request->user()?->is($usuario)) {
            return back()->with('error', 'No puedes eliminar tu propia cuenta activa.');
        }

        $nombre = $usuario->name;
        $usuario->tokens()->delete();
        $usuario->delete();

        return redirect()
            ->route('usuarios.index')
            ->with('success', "El usuario '{$nombre}' fue eliminado del sistema.");
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function availableRolesPayload(): array
    {
        return array_map(
            static fn (RolUsuario $rol): array => [
                'value' => $rol->value,
                'label' => $rol->label(),
            ],
            RolUsuario::cases()
        );
    }
}
