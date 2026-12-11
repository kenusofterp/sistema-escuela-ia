<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

/**
 * Fotos de los alumnos. Se guardan dos archivos privados, sin metadatos
 * (sin GPS ni datos de la cámara):
 *
 * - la foto que se imprime: 600 × 750 (4:5), ya encuadrada;
 * - la original, achicada, con el encuadre elegido (foto_recorte), para poder
 *   volver a ajustarla después (acercar, mover, girar) sin perder calidad.
 *
 * Registra quién marcó la autorización de la familia.
 */
class ProcesadorFoto
{
    /** Por debajo de esto la foto se ve pixelada en la hoja. */
    public const LADO_MINIMO = 120;

    /** Lado mayor de la original guardada (el navegador la manda ya achicada a esto). */
    public const LADO_ORIGINAL = 1600;

    /**
     * @param  string  $recortada  la foto ya encuadrada en el navegador
     * @param  string|null  $original  la foto entera (si es una foto nueva); null = se ajustó la que ya tenía
     * @param  array|null  $recorte  encuadre de Cropper.js sobre la original (x, y, width, height, rotate, scaleX, scaleY)
     */
    public function guardar(Alumno $alumno, string $recortada, User $autoriza, ?string $original = null, ?array $recorte = null): Alumno
    {
        $img = $this->decodificar($recortada);
        if (min($img->width(), $img->height()) < self::LADO_MINIMO) {
            throw ValidationException::withMessages(['foto' => 'La foto es demasiado chica; usá una de al menos '.self::LADO_MINIMO.' px.']);
        }
        $img->cover(config('portadas.foto.ancho', 600), config('portadas.foto.alto', 750));

        $base = "{$alumno->escuela_id}/fotos/{$alumno->id}_".Str::lower(Str::random(12));
        $path = "{$base}.jpg";
        Storage::disk('local')->put($path, $this->jpeg($img, 85));

        // Reencuadrar la misma foto no cambia la autorización de la familia.
        $esAjuste = $original === null && $alumno->foto_original_path;

        $cambios = [
            'foto_path' => $path,
            'foto_recorte' => $this->limpiarRecorte($recorte),
        ];
        if (! $esAjuste) {
            $cambios['autorizacion_foto_at'] = now();
            $cambios['autorizacion_foto_user_id'] = $autoriza->id;
        }
        $borrar = [$alumno->foto_path];

        if ($original !== null) {
            $orig = $this->decodificar($original);
            if (max($orig->width(), $orig->height()) > self::LADO_ORIGINAL + 2) {
                // No vino achicada desde el navegador: el encuadre ya no coincide.
                $orig->scaleDown(self::LADO_ORIGINAL, self::LADO_ORIGINAL);
                $cambios['foto_recorte'] = null;
            }
            $cambios['foto_original_path'] = "{$base}_original.jpg";
            Storage::disk('local')->put($cambios['foto_original_path'], $this->jpeg($orig, 88));
            $borrar[] = $alumno->foto_original_path;
        } elseif (! $alumno->foto_original_path) {
            $cambios['foto_recorte'] = null;
        }

        $alumno->forceFill($cambios)->save();

        foreach (array_filter($borrar) as $viejo) {
            if (! in_array($viejo, [$alumno->foto_path, $alumno->foto_original_path], true)) {
                Storage::disk('local')->delete($viejo);
            }
        }

        return $alumno;
    }

    /**
     * Desde una foto entera (ZIP, celular sin recortar): la guarda como original
     * y la encuadra sola al centro en 4:5. Después se puede ajustar a mano.
     */
    public function guardarDesdeOriginal(Alumno $alumno, string $binario, User $autoriza): Alumno
    {
        $orig = $this->decodificar($binario);
        if (min($orig->width(), $orig->height()) < self::LADO_MINIMO) {
            throw ValidationException::withMessages(['foto' => 'La foto es demasiado chica; usá una de al menos '.self::LADO_MINIMO.' px.']);
        }
        $orig->scaleDown(self::LADO_ORIGINAL, self::LADO_ORIGINAL);
        $original = $this->jpeg($orig, 88);

        [$w, $h] = [$orig->width(), $orig->height()];
        $cw = min($w, (int) floor($h * 4 / 5));
        $ch = (int) round($cw * 5 / 4);
        $recorte = ['x' => intdiv($w - $cw, 2), 'y' => intdiv($h - $ch, 2), 'width' => $cw, 'height' => $ch, 'rotate' => 0, 'scaleX' => 1, 'scaleY' => 1];

        $recortada = $this->jpeg((clone $orig)->crop($cw, $ch, $recorte['x'], $recorte['y']), 92);

        return $this->guardar($alumno, $recortada, $autoriza, $original, $recorte);
    }

    public function quitar(Alumno $alumno): void
    {
        foreach ([$alumno->foto_path, $alumno->foto_original_path] as $p) {
            if ($p) {
                Storage::disk('local')->delete($p);
            }
        }
        $alumno->forceFill(['foto_path' => null, 'foto_original_path' => null, 'foto_recorte' => null])->save();
    }

    private function decodificar(string $binario): ImageInterface
    {
        try {
            return (new ImageManager(new Driver))->decodeBinary($binario);
        } catch (Throwable) {
            throw ValidationException::withMessages(['foto' => 'El archivo no es una imagen válida (JPG, PNG o WebP).']);
        }
    }

    private function jpeg(ImageInterface $img, int $calidad): string
    {
        return (string) $img->encode(new JpegEncoder($calidad, strip: true));
    }

    /** Solo números y en rangos razonables: es un dato que viene del navegador. */
    private function limpiarRecorte(?array $r): ?array
    {
        if (! $r || ! isset($r['width'], $r['height'])) {
            return null;
        }
        $n = fn ($v, $min, $max, $def = 0) => is_numeric($v) ? max($min, min($max, round((float) $v, 2))) : $def;

        return [
            'x' => $n($r['x'] ?? 0, -20000, 20000),
            'y' => $n($r['y'] ?? 0, -20000, 20000),
            'width' => $n($r['width'], 1, 40000, 1),
            'height' => $n($r['height'], 1, 40000, 1),
            'rotate' => $n($r['rotate'] ?? 0, -360, 360),
            'scaleX' => ($r['scaleX'] ?? 1) == -1 ? -1 : 1,
            'scaleY' => ($r['scaleY'] ?? 1) == -1 ? -1 : 1,
        ];
    }
}
