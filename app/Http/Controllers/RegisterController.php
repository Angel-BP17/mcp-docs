<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\RolUsuario;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RegisterController extends Controller
{
    /**
     * Muestra la pantalla de registro de nuevos usuarios.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    /**
     * Registra al usuario con rol estándar, envía el correo de confirmación y redirige al aviso de verificación.
     */
    public function store(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Role::findOrCreate(RolUsuario::Usuario->value, 'web');

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);

        $user->assignRole(RolUsuario::Usuario->value);

        event(new Registered($user));

        Auth::login($user);

        return redirect()->route('verification.notice');
    }
}
