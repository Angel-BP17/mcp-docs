<?php

declare(strict_types=1);

namespace App\Http\Requests\ChatAgentes;

use Illuminate\Foundation\Http\FormRequest;

class StoreRespuestaAgenteRequest extends FormRequest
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
            'mensaje' => ['required', 'string', 'max:5000'],
            'marcar_resuelta' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mensaje.required' => 'Escribe una respuesta antes de enviar.',
        ];
    }
}
