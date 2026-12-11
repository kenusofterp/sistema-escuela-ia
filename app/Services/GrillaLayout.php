<?php

namespace App\Services;

use App\Exceptions\GrillaExcedida;

/**
 * Filas y columnas de la hoja grupal según la cantidad de alumnos.
 * Los tramos están en config/portadas.php y el renderizador JS usa los mismos.
 */
class GrillaLayout
{
    public static function maximo(): int
    {
        return (int) collect(config('portadas.grilla_tramos'))->max('hasta');
    }

    /** @return array{filas:int, columnas:int} */
    public static function para(int $cantidad): array
    {
        if ($cantidad > self::maximo()) {
            throw new GrillaExcedida($cantidad, self::maximo());
        }

        $tramo = collect(config('portadas.grilla_tramos'))->first(fn ($t) => $cantidad <= $t['hasta']);

        return ['filas' => $tramo['filas'], 'columnas' => $tramo['columnas']];
    }
}
