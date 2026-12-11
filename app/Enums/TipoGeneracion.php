<?php

namespace App\Enums;

enum TipoGeneracion: string
{
    case PortadaAlumno = 'portada_alumno';
    case PortadasCurso = 'portadas_curso';
    case Grupales = 'grupales';
    case Completo = 'completo';
    case ZipPorAlumno = 'zip';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PortadaAlumno => 'Portada de un alumno',
            self::PortadasCurso => 'Todas las portadas',
            self::Grupales => 'Hojas grupales',
            self::Completo => 'Portadas + hojas grupales',
            self::ZipPorAlumno => 'ZIP con un PDF por alumno',
        };
    }
}
