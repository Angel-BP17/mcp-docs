<?php

declare(strict_types=1);

namespace App\Http\Requests\ArchivoContexto;

use Illuminate\Foundation\Http\FormRequest;

class MoverArchivoRequest extends FormRequest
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
            'carpeta_destino' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'carpeta_destino.string' => 'La carpeta destino debe ser una ruta válida.',
            'carpeta_destino.max' => 'La ruta de la carpeta destino no debe superar los 150 caracteres.',
        ];
    }
}
