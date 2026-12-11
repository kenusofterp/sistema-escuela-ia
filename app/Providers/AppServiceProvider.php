<?php

namespace App\Providers;

use App\Contracts\PdfRenderer;
use App\Pdf\BrowsershotRenderer;
use App\Pdf\GotenbergRenderer;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PdfRenderer::class, fn () => match (config('portadas.pdf.renderer')) {
            'gotenberg' => new GotenbergRenderer,
            default => new BrowsershotRenderer,
        });
    }

    public function boot(): void
    {
        //
    }
}
