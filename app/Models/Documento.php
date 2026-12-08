<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'proyecto_id',
    'archivo',
    'ruta_relativa',
    'titulo',
    'tipo',
    'tags',
    'hash_sha256',
    'tamano_bytes',
    'total_lineas',
    'ultima_modificacion_at',
    'contenido_texto',
])]
class Documento extends Model
{
    use HasFactory;

    protected $table = 'documentos';

    /**
     * Proyecto al que pertenece el documento indexado.
     *
     * @return BelongsTo<Proyecto, $this>
     */
    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class, 'proyecto_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'tamano_bytes' => 'integer',
            'total_lineas' => 'integer',
            'ultima_modificacion_at' => 'datetime',
        ];
    }
}
