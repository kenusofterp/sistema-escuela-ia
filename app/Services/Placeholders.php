<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\Curso;

/** Valores de los campos dinámicos ({apellido}, {seño}, ...) para una hoja. */
class Placeholders
{
    /** @return array<string, string> */
    public static function para(Curso $curso, ?Alumno $alumno = null): array
    {
        $escuela = $curso->escuela;
        $maestra = $curso->maestra;

        return [
            '{apellido}' => $alumno?->apellido ?? '',
            '{nombre}' => $alumno?->nombre ?? '',
            '{apellido_nombre}' => $alumno?->apellidoNombre() ?? '',
            '{nombre_grilla}' => $alumno?->nombreGrilla() ?? '',
            '{seño}' => $maestra?->nombre_visible ?: ($maestra?->name ?? ''),
            '{escuela}' => $escuela?->nombre ?? '',
            '{escuela_corto}' => $escuela?->nombre_corto ?: ($escuela?->nombre ?? ''),
            '{localidad}' => $escuela?->localidad ?? '',
            '{curso}' => $curso->nombre(),
            '{turno}' => $curso->turno->etiqueta(),
            '{anio}' => (string) $curso->anio_lectivo,
        ];
    }

    /** @return array<string, string> Ejemplo para el editor cuando no se eligió alumno. */
    public static function ejemplo(Curso $curso): array
    {
        $alumno = new Alumno(['apellido' => 'Apellido', 'nombre' => 'Nombre', 'sexo' => 'varon']);

        return self::para($curso, $alumno);
    }
}
