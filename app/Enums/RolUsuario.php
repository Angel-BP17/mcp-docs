<?php

declare(strict_types=1);

namespace App\Enums;

enum RolUsuario: string
{
    case Administrador = 'administrador';
    case Usuario = 'usuario';

    public function label(): string
    {
        return match ($this) {
            self::Administrador => 'Administrador',
            self::Usuario => 'Usuario',
        };
    }
}
