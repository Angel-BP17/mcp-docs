<?php

declare(strict_types=1);

namespace App\Http\Requests\Proyecto;

use App\Models\Proyecto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProyectoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $rawSlug = trim((string) $this->input('slug', ''));

        if ($rawSlug !== '') {
            $normalizedSlug = trim(preg_replace('/[^a-z0-9_-]+/', '-', Str::lower(Str::ascii($rawSlug))) ?? '', '-_');
            $this->merge(['slug' => $normalizedSlug]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Proyecto|null $proyecto */
        $proyecto = $this->route('proyecto');

        return [
            'nombre' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z0-9][a-z0-9_-]{0,63}$/',
                Rule::unique('proyectos', 'slug')->ignore($proyecto?->id),
            ],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'stack' => ['nullable', 'string', 'max:255'],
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
            'slug.required' => 'El identificador (slug) es obligatorio.',
            'slug.regex' => 'El slug solo puede contener letras minúsculas, números, guiones y guiones bajos.',
            'slug.unique' => 'Otro proyecto ya utiliza este identificador (slug).',
        ];
    }
}
