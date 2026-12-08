<?php

declare(strict_types=1);

namespace App\Enums;

enum ModoGuardado: string
{
    case Reemplazar = 'reemplazar';
    case Anexar = 'anexar';
}
