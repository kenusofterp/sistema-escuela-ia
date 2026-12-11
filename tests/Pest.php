<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/** Concepto de cobro con sus cuotas, como lo crea la maestra. Montos en pesos. */
function crearConcepto(\App\Models\Curso $curso, array $datos = []): \App\Models\ConceptoCobro
{
    return (new \App\Actions\Cobros\GuardarConcepto)($curso, $datos + [
        'nombre' => 'Carpeta',
        'tipo' => 'unico',
        'monto_centavos' => ($datos['monto'] ?? 5000) * 100,
        'vencimiento' => null,
        'mes_desde' => 3,
        'mes_hasta' => 12,
        'dia_vencimiento' => 10,
    ]);
}

/** Crea un alumno de la escuela del curso y lo inscribe. */
function inscribirAlumno(\App\Models\Curso $curso, array $datos = []): \App\Models\Alumno
{
    $alumno = \App\Models\Alumno::factory()->create($datos + ['escuela_id' => $curso->escuela_id]);
    (new \App\Actions\InscribirAlumno)($curso, $alumno);

    return $alumno;
}

/** Registra un pago en efectivo. @param array<int,int> $imputaciones [cuota_id => centavos] */
function pagar(\App\Models\Curso $curso, \App\Models\Alumno $alumno, array $imputaciones, ?\Illuminate\Http\UploadedFile $comprobante = null): \App\Models\Pago
{
    return app(\App\Actions\Cobros\RegistrarPago::class)(
        $curso, $alumno, $imputaciones, now()->toDateString(), \App\Enums\MedioPago::Efectivo,
        auth()->user() ?? \App\Models\User::factory()->create(), $comprobante,
    );
}
