<?php

namespace App\Support;

/** Montos en pesos: se guardan en centavos enteros y se muestran como "$ 12.345,50". */
class Dinero
{
    /**
     * Convierte lo que escribe la maestra ("12.345,50", "12345.5", "$ 1500") a centavos.
     * Devuelve null si no es un número válido.
     */
    public static function aCentavos(string|int|float|null $valor): ?int
    {
        if ($valor === null) {
            return null;
        }
        if (is_int($valor)) {
            return $valor * 100;
        }
        if (is_float($valor)) {
            return (int) round($valor * 100);
        }

        $v = preg_replace('/[\s$]/u', '', trim($valor));
        if ($v === '' || ! preg_match('/^-?[\d.,]+$/', $v)) {
            return null;
        }

        $ultimaComa = strrpos($v, ',');
        $ultimoPunto = strrpos($v, '.');

        if ($ultimaComa !== false && $ultimoPunto !== false) {
            // El separador decimal es el que aparece último.
            $decimal = $ultimaComa > $ultimoPunto ? ',' : '.';
        } elseif ($ultimaComa !== false) {
            $decimal = ',';
        } elseif ($ultimoPunto !== false) {
            // "1.500" es mil quinientos (miles); "1.5" o "1.50" es decimal.
            $decimales = strlen($v) - $ultimoPunto - 1;
            $decimal = (substr_count($v, '.') === 1 && $decimales <= 2) ? '.' : null;
        } else {
            $decimal = null;
        }

        if ($decimal === null) {
            $entero = str_replace(['.', ','], '', $v);
            $frac = '';
        } else {
            $pos = strrpos($v, $decimal);
            $entero = str_replace(['.', ','], '', substr($v, 0, $pos));
            $frac = substr($v, $pos + 1);
            if (! ctype_digit($frac) || strlen($frac) > 2) {
                return null;
            }
        }

        $negativo = str_starts_with($entero, '-');
        $entero = ltrim($entero, '-');
        if ($entero === '') {
            $entero = '0';
        }
        if (! ctype_digit($entero) || strlen($entero) > 13) {
            return null;
        }

        $centavos = ((int) $entero) * 100 + (int) str_pad($frac, 2, '0');

        return $negativo ? -$centavos : $centavos;
    }

    /** "$ 12.345,50"; sin decimales si son ",00". */
    public static function formato(?int $centavos): string
    {
        $c = (int) $centavos;
        $abs = abs($c);
        $decimales = $abs % 100 === 0 ? 0 : 2;
        $txt = number_format($abs / 100, $decimales, ',', '.');

        return ($c < 0 ? '-' : '').'$ '.$txt;
    }

    /** Para cargar en un input: "12345,50" o "12345". */
    public static function paraInput(?int $centavos): string
    {
        if ($centavos === null) {
            return '';
        }

        return $centavos % 100 === 0 ? (string) intdiv($centavos, 100) : number_format($centavos / 100, 2, ',', '');
    }

    /** Regla de validación: monto positivo en el formato que acepta aCentavos(). */
    public static function regla(bool $permitirCero = false): \Closure
    {
        return function (string $atributo, mixed $valor, \Closure $falla) use ($permitirCero) {
            $c = self::aCentavos(is_string($valor) || is_numeric($valor) ? (string) $valor : null);
            if ($c === null) {
                $falla('Escribí un monto válido, por ejemplo 1500 o 1.500,50.');
            } elseif ($c < 0 || (! $permitirCero && $c === 0)) {
                $falla($permitirCero ? 'El monto no puede ser negativo.' : 'El monto tiene que ser mayor a cero.');
            }
        };
    }
}
