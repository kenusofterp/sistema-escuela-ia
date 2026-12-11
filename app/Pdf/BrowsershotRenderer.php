<?php

namespace App\Pdf;

use App\Contracts\PdfRenderer;
use Spatie\Browsershot\Browsershot;
use Spatie\Browsershot\Enums\Polling;

/** Chromium local vía Puppeteer (necesita Node y `npx puppeteer browsers install chrome`). */
class BrowsershotRenderer implements PdfRenderer
{
    public function render(string $html, bool $documento = false): string
    {
        $cfg = config('portadas.pdf');

        $b = Browsershot::html($html)->showBackground();
        if ($documento) {
            $b->format('A4')->margins(16, 16, 18, 16)
                ->showBrowserHeaderAndFooter()
                ->headerHtml('<span></span>')
                ->footerHtml('<div style="font-size:8px;color:#888;width:100%;text-align:center;font-family:sans-serif"><span class="pageNumber"></span> / <span class="totalPages"></span></div>');
        } else {
            $b->paperSize(297, 210, 'mm')->margins(0, 0, 0, 0);
        }
        $b
            ->waitForFunction('window.__portadasListas === true', Polling::RequestAnimationFrame, $cfg['timeout'] * 1000)
            ->timeout($cfg['timeout'])
            ->noSandbox()
            ->setOption('args', ['--disable-web-security', '--font-render-hinting=none'])
            ->setNodeModulePath(base_path('node_modules'));

        if ($cfg['node_binary']) {
            $b->setNodeBinary($cfg['node_binary']);
        }
        if ($cfg['npm_binary']) {
            $b->setNpmBinary($cfg['npm_binary']);
        }
        if ($cfg['chrome_path']) {
            $b->setChromePath($cfg['chrome_path']);
        }

        return $b->pdf();
    }
}
