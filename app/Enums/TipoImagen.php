<?php

namespace App\Enums;

enum TipoImagen: string
{
    case Fondo = 'fondo';
    case Dibujo = 'dibujo';
    case Foto = 'foto';

    public function etiqueta(): string
    {
        return ucfirst($this->value);
    }
}
