<?php

namespace App\Enums;

enum EstadoCuota: string
{
    case Pagado = 'pagado';
    case Parcial = 'parcial';
    case Pendiente = 'pendiente';
    case Vencido = 'vencido';
    case Exento = 'exento';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pagado => 'Pagado',
            self::Parcial => 'Pago parcial',
            self::Pendiente => 'Pendiente',
            self::Vencido => 'Vencido',
            self::Exento => 'Exento',
        };
    }

    /** Color de Flux para el badge. */
    public function color(): string
    {
        return match ($this) {
            self::Pagado => 'green',
            self::Parcial => 'amber',
            self::Pendiente => 'zinc',
            self::Vencido => 'red',
            self::Exento => 'sky',
        };
    }

    /** Clases del chip de la grilla. */
    public function clases(): string
    {
        return match ($this) {
            self::Pagado => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
            self::Parcial => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
            self::Pendiente => 'bg-zinc-100 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300',
            self::Vencido => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
            self::Exento => 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300',
        };
    }
}
