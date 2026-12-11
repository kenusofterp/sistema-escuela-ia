<?php

namespace App\Enums;

enum TipoConcepto: string
{
    case Unico = 'unico';
    case Mensual = 'mensual';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Unico => 'Pago único',
            self::Mensual => 'Cuota mensual',
        };
    }
}
