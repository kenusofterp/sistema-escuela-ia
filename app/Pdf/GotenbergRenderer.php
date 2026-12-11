<?php

namespace App\Pdf;

use App\Contracts\PdfRenderer;
use Illuminate\Support\Facades\Http;

/** Alternativa para hostings sin Chromium: contenedor Gotenberg (https://gotenberg.dev). */
class GotenbergRenderer implements PdfRenderer
{
    public function render(string $html, bool $documento = false): string
    {
        $cfg = config('portadas.pdf');

        return Http::timeout($cfg['timeout'])
            ->attach('files', $html, 'index.html')
            ->post(rtrim($cfg['gotenberg_url'], '/').'/forms/chromium/convert/html', ($documento ? [
                'paperWidth' => '8.2677', 'paperHeight' => '11.6929',
                'marginTop' => '0.63', 'marginBottom' => '0.71', 'marginLeft' => '0.63', 'marginRight' => '0.63',
            ] : [
                'paperWidth' => '11.6929',   // 297 mm
                'paperHeight' => '8.2677',   // 210 mm
                'marginTop' => '0', 'marginBottom' => '0', 'marginLeft' => '0', 'marginRight' => '0',
            ]) + [
                'printBackground' => 'true',
                'preferCssPageSize' => 'true',
                'waitForExpression' => 'window.__portadasListas === true',
            ])
            ->throw()
            ->body();
    }
}
