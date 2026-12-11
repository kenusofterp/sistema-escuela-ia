<?php

namespace App\Enums;

enum TipoAjuste: string
{
    case Exento = 'exento';
    case Monto = 'monto';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Exento => 'Exento',
            self::Monto => 'Monto propio',
        };
    }
}
