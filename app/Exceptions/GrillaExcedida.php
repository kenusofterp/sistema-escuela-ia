<?php

namespace App\Exceptions;

use RuntimeException;

class GrillaExcedida extends RuntimeException
{
    public function __construct(public int $cantidad, public int $maximo, public ?string $sexo = null)
    {
        parent::__construct(sprintf(
            'La hoja grupal%s tiene %d alumnos y entran como máximo %d en una sola hoja.',
            $sexo ? " de {$sexo}" : '',
            $cantidad,
            $maximo,
        ));
    }
}
