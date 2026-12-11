<?php

namespace App\Contracts;

interface PdfRenderer
{
    /**
     * Convierte un HTML autocontenido en PDF A4 con fondos. Espera a que la
     * página marque window.__portadasListas.
     *
     * - Por defecto: apaisado y sin márgenes (las portadas).
     * - $documento = true: vertical, con márgenes y número de página (el manual).
     *
     * @return string bytes del PDF
     */
    public function render(string $html, bool $documento = false): string;
}
