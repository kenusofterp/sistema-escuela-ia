<?php

namespace App\Http\Controllers;

use App\Models\Generacion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GeneracionController extends Controller
{
    public function descargar(Generacion $generacion): StreamedResponse
    {
        Gate::authorize('view', $generacion->curso);
        abort_unless($generacion->lista() && Storage::disk('local')->exists($generacion->pdf_path), 404);

        $curso = $generacion->curso;
        $ext = pathinfo($generacion->pdf_path, PATHINFO_EXTENSION);
        $nombre = Str::slug("portadas {$curso->nombre()} {$curso->turno->value} {$curso->anio_lectivo} {$generacion->tipo->value}").'.'.$ext;

        return Storage::disk('local')->download($generacion->pdf_path, $nombre);
    }
}
