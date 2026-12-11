<?php

namespace App\Http\Controllers;

use App\Models\AccesoArchivo;
use App\Models\Alumno;
use App\Models\Escuela;
use App\Models\Gasto;
use App\Models\Pago;
use App\Models\Imagen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve fotos, logos e imágenes del disco privado. Solo con URL firmada
 * (middleware "signed") y además con la policy del usuario logueado.
 */
class ArchivoController extends Controller
{
    public function __invoke(Request $request, string $tipo, int $id): StreamedResponse
    {
        $path = match ($tipo) {
            'foto' => $this->foto($id),
            'foto_original' => $this->foto($id, original: true),
            'logo' => $this->logo($id),
            'imagen' => $this->imagen($id),
            'pago' => $this->comprobante(Pago::findOrFail($id)),
            'gasto' => $this->comprobante(Gasto::findOrFail($id)),
            default => abort(404),
        };

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        if (in_array($tipo, ['foto', 'foto_original'], true)) {
            AccesoArchivo::registrar($request, $tipo, $id);
        }

        $headers = [
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ];
        // El visor de PDF del navegador no funciona con una CSP tan cerrada.
        if (! str_ends_with($path, '.pdf')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'";
        }

        return Storage::disk('local')->response($path, null, $headers);
    }

    /** Comprobante de un pago o boleta de un gasto: lo ve quien ve el curso. */
    private function comprobante(Pago|Gasto $registro): ?string
    {
        Gate::authorize('view', $registro->curso()->withoutGlobalScopes()->firstOrFail());

        return $registro->comprobante_path;
    }

    private function foto(int $id, bool $original = false): ?string
    {
        $alumno = Alumno::findOrFail($id);
        Gate::authorize('verFoto', $alumno);

        return $original ? $alumno->foto_original_path : $alumno->foto_path;
    }

    private function logo(int $id): ?string
    {
        $escuela = Escuela::findOrFail($id);
        Gate::authorize('view', $escuela);

        return $escuela->logo_path;
    }

    private function imagen(int $id): ?string
    {
        $imagen = Imagen::findOrFail($id);
        Gate::authorize('view', $imagen);

        return $imagen->path;
    }
}
