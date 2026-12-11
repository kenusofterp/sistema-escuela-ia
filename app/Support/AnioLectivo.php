<?php

namespace App\Support;

/** Año lectivo elegido en el selector global (sesión); arranca en el año en curso. */
class AnioLectivo
{
    public static function actual(): int
    {
        return (int) session('anio_lectivo', now()->year);
    }

    public static function elegir(int $anio): void
    {
        session(['anio_lectivo' => $anio]);
    }

    /** @return list<int> */
    public static function opciones(): array
    {
        $hoy = now()->year;

        return range($hoy + 1, $hoy - 5);
    }
}
