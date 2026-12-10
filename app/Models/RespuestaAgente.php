<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'consulta_id',
    'user_id',
    'token_id',
    'agente_autor',
    'es_humano',
    'mensaje',
])]
class RespuestaAgente extends Model
{
    protected $table = 'respuestas_agentes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_humano' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ConsultaAgente, $this>
     */
    public function consulta(): BelongsTo
    {
        return $this->belongsTo(ConsultaAgente::class, 'consulta_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
