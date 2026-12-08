<?php

declare(strict_types=1);

namespace App\Enums;

enum AccionDocumento: string
{
    case Creado = 'creado';
    case Reemplazado = 'reemplazado';
    case Anexado = 'anexado';
    case Eliminado = 'eliminado';
}
