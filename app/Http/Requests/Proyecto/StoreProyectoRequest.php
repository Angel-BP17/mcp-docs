<?php

declare(strict_types=1);

namespace App\Http\Requests\Proyecto;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreProyectoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $rawSlug = trim((string) $this->input('slug', ''));
        $rawNombre = trim((string) $this->input('nombre', ''));

        $candidate = $rawSlug !== '' ? $rawSlug : $rawNombre;
        $normalizedSlug = trim(preg_replace('/[^a-z0-9_-]+/', '-', Str::lower(Str::ascii($candidate))) ?? '', '-_');

        $this->merge([
            'slug' => $normalizedSlug,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z0-9][a-z0-9_-]{0,63}$/',
                Rule::unique('proyectos', 'slug'),
            ],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'stack' => ['nullable', 'string', 'max:255'],
            'inicializar_plantillas' => ['nullable', 'boolean'],
            'miembros_ids' => ['nullable', 'array'],
            'miembros_ids.*' => ['integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del proyecto es obligatorio.',
            'slug.required' => 'El identificador (slug) del proyecto es obligatorio.',
            'slug.regex' => 'El slug solo puede contener letras minúsculas, números, guiones y guiones bajos.',
            'slug.unique' => 'Ya existe un proyecto registrado con este identificador (slug).',
        ];
    }
}
