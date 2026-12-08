<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User|null $usuario */
        $usuario = $this->route('usuario');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($usuario?->id),
            ],
            'password' => ['nullable', 'string', 'confirmed', Password::min(8)],
            'role' => ['required', 'string', Rule::enum(RolUsuario::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre completo del usuario es obligatorio.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'email.unique' => 'Otro usuario ya tiene asignado este correo electrónico.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
            'role.required' => 'Debes asignar un rol al usuario.',
            'role.enum' => 'El rol seleccionado no es válido.',
        ];
    }
}
