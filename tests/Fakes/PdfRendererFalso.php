<?php

namespace Tests\Fakes;

use App\Contracts\PdfRenderer;

/** Guarda el HTML recibido y devuelve un "PDF" de mentira. */
class PdfRendererFalso implements PdfRenderer
{
    /** @var list<string> */
    public array $htmls = [];

    public function render(string $html, bool $documento = false): string
    {
        $this->htmls[] = $html;

        return '%PDF-falso '.count($this->htmls);
    }

    /** Páginas del último documento: el array "paginas" incrustado en el HTML. */
    public function paginas(int $i = -1): array
    {
        $html = $this->htmls[$i < 0 ? count($this->htmls) + $i : $i];
        preg_match('/var paginas = (.*?);\n/s', $html, $m);

        return json_decode($m[1], true);
    }
}
