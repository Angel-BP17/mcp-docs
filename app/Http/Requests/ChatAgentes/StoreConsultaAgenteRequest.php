<?php

declare(strict_types=1);

namespace App\Http\Requests\ChatAgentes;

use Illuminate\Foundation\Http\FormRequest;

class StoreConsultaAgenteRequest extends FormRequest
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
            'proyecto_slug' => ['required', 'string', 'max:64'],
            'agente_destino' => ['nullable', 'string', 'max:100'],
            'asunto' => ['required', 'string', 'max:160'],
            'pregunta' => ['required', 'string', 'max:5000'],
            'archivo_relacionado' => ['nullable', 'string', 'max:180'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proyecto_slug.required' => 'Selecciona el proyecto de la consulta.',
            'asunto.required' => 'Indica un asunto breve para el hilo.',
            'pregunta.required' => 'Escribe la pregunta o duda técnica.',
        ];
    }
}
