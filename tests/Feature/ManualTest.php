<?php

use App\Contracts\PdfRenderer;
use App\Enums\Rol;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Fakes\PdfRendererFalso;

test('el manual se ve sin entrar y se descarga en PDF (y el PDF queda guardado)', function () {
    Storage::fake('local');
    $pdf = new PdfRendererFalso;
    $this->app->instance(PdfRenderer::class, $pdf);

    $this->get(route('manual'))->assertOk()->assertSee('Empezar desde cero')->assertSee('Descargar PDF');

    $this->get(route('manual.pdf'))->assertOk()->assertDownload();
    $this->get(route('manual.pdf'))->assertOk();
    expect($pdf->htmls)->toHaveCount(1) // la segunda vez sale del archivo guardado
        ->and($pdf->htmls[0])->toContain('data:image/png;base64,');
});

test('crear el superadmin desde la consola', function () {
    $this->artisan('portadas:crear-superadmin', ['--email' => 'Admin@Escuela.test', '--nombre' => 'Admin', '--password' => 'clave-segura-1'])
        ->assertSuccessful();

    $u = User::where('email', 'admin@escuela.test')->sole();
    expect($u->rol)->toBe(Rol::Superadmin)->and($u->escuela_id)->toBeNull();

    $this->artisan('portadas:crear-superadmin', ['--email' => 'admin@escuela.test', '--nombre' => 'Otro', '--password' => 'clave-segura-1'])
        ->assertFailed();
});
