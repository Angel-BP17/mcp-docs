<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'proyecto_id',
    'user_id',
    'token_id',
    'agente_origen',
    'agente_destino',
    'asunto',
    'pregunta',
    'archivo_relacionado',
    'estado',
    'resuelta_at',
])]
class ConsultaAgente extends Model
{
    protected $table = 'consultas_agentes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resuelta_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Proyecto, $this>
     */
    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class, 'proyecto_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<RespuestaAgente, $this>
     */
    public function respuestas(): HasMany
    {
        return $this->hasMany(RespuestaAgente::class, 'consulta_id')->orderBy('created_at')->orderBy('id');
    }
}
