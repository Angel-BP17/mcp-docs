<?php

declare(strict_types=1);

namespace App\Http\Requests\Carpeta;

use Illuminate\Foundation\Http\FormRequest;

class CrearCarpetaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Indica el nombre o ruta de la carpeta a crear.',
            'nombre.max' => 'La ruta de la carpeta no debe superar los 150 caracteres.',
        ];
    }
}
