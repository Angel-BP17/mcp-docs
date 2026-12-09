<?php

declare(strict_types=1);

namespace App\Http\Requests\ArchivoContexto;

use App\Enums\ModoGuardado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateArchivoContextoRequest extends FormRequest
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
            'nuevo_archivo' => ['required', 'string', 'max:180'],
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
            'nuevo_archivo.required' => 'El nombre del archivo Markdown es obligatorio.',
            'contenido.required' => 'El contenido Markdown no puede quedar vacío.',
            'modo.enum' => 'El modo de actualización debe ser "reemplazar" o "anexar".',
        ];
    }
}
