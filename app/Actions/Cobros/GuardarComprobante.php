<?php

namespace App\Actions\Cobros;

use App\Models\Curso;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;

/**
 * Guarda un comprobante de transferencia o una boleta en el disco privado.
 * Las fotos se re-codifican (se reducen y se les quita el EXIF); los PDF se guardan tal cual.
 */
class GuardarComprobante
{
    /** Lado mayor de las fotos: alcanza para leer cualquier ticket. */
    private const MAX_LADO = 2400;

    /** Reglas de validación del archivo (hasta 10 MB). */
    public const REGLAS = ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf'];

    public const MENSAJES = [
        'mimes' => 'El comprobante tiene que ser una foto (JPG, PNG, WEBP) o un PDF.',
        'mimetypes' => 'El comprobante tiene que ser una foto (JPG, PNG, WEBP) o un PDF.',
        'max' => 'El comprobante no puede pesar más de 10 MB.',
    ];

    /** @return array{path: string, mime: string} */
    public function __invoke(UploadedFile $archivo, Curso $curso): array
    {
        $base = "cobros/{$curso->escuela_id}/{$curso->id}/".Str::uuid();

        if ($archivo->getMimeType() === 'application/pdf') {
            $path = "{$base}.pdf";
            Storage::disk('local')->put($path, $archivo->get());

            return ['path' => $path, 'mime' => 'application/pdf'];
        }

        $img = (new ImageManager(new Driver))->decodePath($archivo->getRealPath());
        if (max($img->width(), $img->height()) > self::MAX_LADO) {
            $img->scaleDown(self::MAX_LADO, self::MAX_LADO);
        }
        $path = "{$base}.jpg";
        Storage::disk('local')->put($path, (string) $img->encode(new JpegEncoder(85, strip: true)));

        return ['path' => $path, 'mime' => 'image/jpeg'];
    }

    public static function borrar(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }
}
