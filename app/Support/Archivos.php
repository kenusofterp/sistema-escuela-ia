<?php

namespace App\Support;

use App\Models\Alumno;
use App\Models\Escuela;
use App\Models\Gasto;
use App\Models\Pago;
use App\Models\Imagen;
use Illuminate\Support\Facades\URL;

/**
 * URLs firmadas (vencen a los 10 minutos) para fotos, logos e imágenes del
 * disco privado. Nunca se sirven desde public/.
 */
class Archivos
{
    public static function foto(Alumno $alumno): ?string
    {
        return $alumno->foto_path ? self::url('foto', $alumno->id, $alumno->foto_path) : null;
    }

    /** La foto original sin recortar (solo para volver a encuadrarla). */
    public static function fotoOriginal(Alumno $alumno): ?string
    {
        return $alumno->foto_original_path ? self::url('foto_original', $alumno->id, $alumno->foto_original_path) : null;
    }

    public static function logo(Escuela $escuela): ?string
    {
        return $escuela->logo_path ? self::url('logo', $escuela->id, $escuela->logo_path) : null;
    }

    public static function imagen(Imagen $imagen): string
    {
        return self::url('imagen', $imagen->id, $imagen->path);
    }

    /** Comprobante de transferencia de un pago, o boleta de un gasto. */
    public static function comprobante(Pago|Gasto $registro): ?string
    {
        return $registro->comprobante_path
            ? self::url($registro instanceof Pago ? 'pago' : 'gasto', $registro->id, $registro->comprobante_path)
            : null;
    }

    /** El hash del path invalida la caché del navegador cuando el archivo cambia. */
    private static function url(string $tipo, int $id, string $path): string
    {
        return URL::temporarySignedRoute(
            'archivos.ver',
            now()->addMinutes(config('portadas.url_firmada_minutos')),
            ['tipo' => $tipo, 'id' => $id, 'v' => substr(md5($path), 0, 8)],
        );
    }
}
