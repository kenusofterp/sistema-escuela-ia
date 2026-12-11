<?php

namespace App\Actions;

use App\Models\Escuela;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class GuardarLogoEscuela
{
    public function __invoke(Escuela $escuela, UploadedFile $archivo): void
    {
        $ext = strtolower($archivo->getClientOriginalExtension()) === 'svg' ? 'svg' : 'png';
        $contenido = $archivo->get();

        if ($ext === 'svg') {
            $limpio = (new Sanitizer)->sanitize($contenido);
            if (! $limpio) {
                throw ValidationException::withMessages(['logo' => 'El SVG no es válido.']);
            }
            $contenido = $limpio;
        }

        $path = "escuelas/{$escuela->id}/logo-".now()->format('YmdHis').".{$ext}";
        Storage::disk('local')->put($path, $contenido);

        if ($escuela->logo_path) {
            Storage::disk('local')->delete($escuela->logo_path);
        }
        $escuela->update(['logo_path' => $path]);
    }
}
