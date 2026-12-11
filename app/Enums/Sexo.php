<?php

namespace App\Enums;

enum Sexo: string
{
    case Varon = 'varon';
    case Mujer = 'mujer';

    public function etiqueta(): string
    {
        return $this === self::Varon ? 'Varón' : 'Mujer';
    }

    public function plural(): string
    {
        return $this === self::Varon ? 'Varones' : 'Mujeres';
    }

    /** Título de la hoja grupal. */
    public function tituloGrupal(): string
    {
        return $this === self::Varon ? 'Mis compañeritos' : 'Mis compañeritas';
    }

    /** Desde la columna "sexo" de un Excel/CSV: V/M, varón/mujer, H, F... */
    public static function desdeTexto(?string $valor): ?self
    {
        $v = mb_strtolower(trim((string) $valor));

        return match (true) {
            // En la planilla del PRD "M" es mujer, así que "m" nunca es masculino.
            in_array($v, ['v', 'varon', 'varón', 'h', 'hombre', 'masculino', 'nene', 'niño'], true) => self::Varon,
            in_array($v, ['m', 'mujer', 'f', 'femenino', 'nena', 'niña'], true) => self::Mujer,
            default => null,
        };
    }
}
