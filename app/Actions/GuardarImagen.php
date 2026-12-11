<?php

namespace App\Actions;

use App\Enums\TipoImagen;
use App\Models\Imagen;
use App\Models\User;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\ImageManager;

/** Sube una imagen a la biblioteca (de la maestra, o compartida si la sube el directivo). */
class GuardarImagen
{
    /** Lado mayor máximo: A4 a 300 dpi. */
    private const MAX_LADO = 3508;

    public function __invoke(UploadedFile $archivo, User $user, TipoImagen $tipo, bool $compartida, ?string $nombre = null): Imagen
    {
        $ext = strtolower($archivo->getClientOriginalExtension());
        $nombre = Str::limit($nombre ?: pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME), 120, '');
        $base = "imagenes/{$user->escuela_id}/".Str::uuid();

        if ($ext === 'svg') {
            $svg = (new Sanitizer)->sanitize($archivo->get());
            if (! $svg) {
                throw ValidationException::withMessages(['archivo' => 'El SVG no es válido.']);
            }
            $path = "{$base}.svg";
            Storage::disk('local')->put($path, $svg);
            $mime = 'image/svg+xml';
            $ancho = $alto = null;
        } else {
            $img = (new ImageManager(new Driver))->decodePath($archivo->getRealPath());
            if (max($img->width(), $img->height()) > self::MAX_LADO) {
                $img->scaleDown(self::MAX_LADO, self::MAX_LADO);
            }
            $png = $ext === 'png';
            $path = $base.($png ? '.png' : '.jpg');
            Storage::disk('local')->put($path, (string) $img->encode($png ? new PngEncoder : new JpegEncoder(88, strip: true)));
            $mime = $png ? 'image/png' : 'image/jpeg';
            [$ancho, $alto] = [$img->width(), $img->height()];
        }

        return Imagen::create([
            'escuela_id' => $user->escuela_id,
            'user_id' => $compartida ? null : $user->id,
            'nombre' => $nombre,
            'tipo' => $tipo,
            'path' => $path,
            'mime' => $mime,
            'ancho_px' => $ancho,
            'alto_px' => $alto,
            'derechos_aceptados_at' => now(),
        ]);
    }
}
