<?php

declare(strict_types=1);

namespace App\Http\Requests\ArchivoContexto;

use App\Enums\ModoGuardado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreArchivoContextoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'proyecto_slug' => ['required', 'string', 'max:64'],
            'archivo' => ['required', 'string', 'max:180'],
            'contenido' => ['required', 'string'],
            'modo' => ['required', 'string', Rule::enum(ModoGuardado::class)],
            'mensaje_commit' => ['nullable', 'string', 'max:180'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proyecto_slug.required' => 'Debes seleccionar el proyecto al que pertenece el archivo.',
            'proyecto_slug.exists' => 'El proyecto seleccionado no existe.',
            'archivo.required' => 'Debes asignar un nombre al archivo Markdown (ej. api-contratos.md).',
            'contenido.required' => 'El contenido Markdown del documento no puede estar vacío.',
            'modo.enum' => 'El modo de escritura debe ser "reemplazar" o "anexar".',
        ];
    }
}
