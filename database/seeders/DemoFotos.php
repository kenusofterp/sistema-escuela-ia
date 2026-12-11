<?php

namespace Database\Seeders;

use App\Models\Alumno;
use Illuminate\Support\Facades\Storage;

/** Fotos de demo (iniciales sobre color), 600 × 750 como las reales. Solo para el seeder. */
class DemoFotos
{
    public static function para(Alumno $alumno): void
    {
        $img = imagecreatetruecolor(600, 750);
        $colores = [[0x90, 0xCA, 0xF9], [0xF4, 0x8F, 0xB1], [0xA5, 0xD6, 0xA7], [0xFF, 0xCC, 0x80], [0xCE, 0x93, 0xD8], [0x80, 0xDE, 0xEA]];
        [$r, $g, $b] = $colores[$alumno->id % count($colores)];
        imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));

        $claro = imagecolorallocate($img, min(255, $r + 40), min(255, $g + 40), min(255, $b + 40));
        imagefilledellipse($img, 300, 300, 250, 270, $claro);
        imagefilledellipse($img, 300, 760, 520, 520, $claro);

        $blanco = imagecolorallocate($img, 255, 255, 255);
        $ini = mb_strtoupper(mb_substr($alumno->nombre, 0, 1).mb_substr($alumno->apellido, 0, 1));
        // fuente bitmap ampliada: dibujar chico y escalar
        $chico = imagecreatetruecolor(20, 16);
        imagefill($chico, 0, 0, $claro);
        imagecolortransparent($chico, $claro);
        imagestring($chico, 5, 1, 0, $ini, imagecolorallocate($chico, $r - 40 < 0 ? 0 : $r - 40, max(0, $g - 40), max(0, $b - 40)));
        imagecopyresized($img, $chico, 175, 225, 0, 0, 250, 200, 20, 16);

        ob_start();
        imagejpeg($img, null, 85);
        $path = "alumnos/{$alumno->escuela_id}/{$alumno->id}.jpg";
        Storage::disk('local')->put($path, ob_get_clean());

        $alumno->update(['foto_path' => $path, 'autorizacion_foto_at' => now()]);
    }
}
