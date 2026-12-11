<?php

namespace App\Http\Controllers;

use App\Contracts\PdfRenderer;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Manual de uso: en pantalla y en PDF. El PDF se genera con el mismo
 * renderizador que las portadas y se guarda: solo se rehace cuando cambian
 * el manual o sus capturas.
 */
class ManualController extends Controller
{
    public function show(): View
    {
        return view('manual.manual', ['pdf' => false]);
    }

    public function pdf(PdfRenderer $renderer): StreamedResponse
    {
        $disco = Storage::disk('local');
        $path = 'manual/manual-'.$this->version().'.pdf';

        if (! $disco->exists($path)) {
            $disco->deleteDirectory('manual');
            $disco->put($path, $renderer->render(view('manual.manual', ['pdf' => true])->render(), documento: true));
        }

        return $disco->download($path, 'Manual - '.config('app.name').'.pdf');
    }

    /** Cambia si se modifica el manual o alguna captura. */
    private function version(): string
    {
        $archivos = array_merge([resource_path('views/manual/manual.blade.php')], glob(public_path('manual-img/*.png')) ?: []);

        return substr(md5(implode('|', array_map(fn ($f) => $f.filemtime($f), $archivos))), 0, 12);
    }
}
