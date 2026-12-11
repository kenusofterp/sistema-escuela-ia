<?php

namespace App\Enums;

enum Turno: string
{
    case Manana = 'manana';
    case Tarde = 'tarde';
    case Vespertino = 'vespertino';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Manana => 'Mañana',
            self::Tarde => 'Tarde',
            self::Vespertino => 'Vespertino',
        };
    }
}
