<?php

declare(strict_types=1);

namespace App\Http\Requests\Carpeta;

use Illuminate\Foundation\Http\FormRequest;

class MoverCarpetaRequest extends FormRequest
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
            'nuevo_nombre' => ['required', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nuevo_nombre.required' => 'Indica el nuevo nombre o ruta de la carpeta.',
            'nuevo_nombre.max' => 'La ruta de la carpeta no debe superar los 150 caracteres.',
        ];
    }
}
