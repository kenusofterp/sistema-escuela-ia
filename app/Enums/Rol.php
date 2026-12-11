<?php

namespace App\Enums;

enum Rol: string
{
    case Superadmin = 'superadmin';
    case Directivo = 'directivo';
    case Maestra = 'maestra';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadmin',
            self::Directivo => 'Directivo',
            self::Maestra => 'Maestra',
        };
    }
}
