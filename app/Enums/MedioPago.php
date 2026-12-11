<?php

namespace App\Enums;

enum MedioPago: string
{
    case Efectivo = 'efectivo';
    case Transferencia = 'transferencia';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Efectivo => 'Efectivo',
            self::Transferencia => 'Transferencia',
            self::Otro => 'Otro',
        };
    }
}
