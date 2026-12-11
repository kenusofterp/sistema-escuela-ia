<?php

use App\Actions\InscribirAlumno;
use App\Enums\TipoGeneracion;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Generacion;
use App\Models\Tema;
use App\Models\User;
use App\Services\GeneradorPortadas;
use Database\Seeders\DemoFotos;
use Database\Seeders\TemasBaseSeeder;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

/*
 * Genera PDFs de verdad con Chromium. Más lento: `php vendor/bin/pest --group=pdf`.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TemasBaseSeeder::class);
    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id]);
});

function generarReal(Curso $curso, TipoGeneracion $tipo): array
{
    $g = Generacion::create(['escuela_id' => $curso->escuela_id, 'curso_id' => $curso->id, 'anio_lectivo' => $curso->anio_lectivo, 'tipo' => $tipo]);
    $t = microtime(true);
    app(GeneradorPortadas::class)->procesar($g);

    return [(new Parser)->parseContent(Storage::disk('local')->get($g->pdf_path)), microtime(true) - $t];
}

test('un curso de 25 alumnos genera 25 portadas y 2 grupales en un PDF A4 apaisado en menos de 60 s', function () {
    $alumnos = Alumno::factory()->count(13)->varon()->for($this->escuela)->create()
        ->concat(Alumno::factory()->count(12)->mujer()->for($this->escuela)->create());
    foreach ($alumnos as $a) {
        (new InscribirAlumno)($this->curso, $a);
        DemoFotos::para($a);
    }

    [$pdf, $segundos] = generarReal($this->curso, TipoGeneracion::Completo);

    expect($pdf->getPages())->toHaveCount(27)
        ->and($segundos)->toBeLessThan(60);

    // A4 apaisado: 841.89 × 595.28 pt
    $caja = $pdf->getPages()[0]->getDetails()['MediaBox'];
    expect((float) $caja[2])->toEqualWithDelta(841.89, 1)->and((float) $caja[3])->toEqualWithDelta(595.28, 1);
})->group('pdf');

test('un apellido y nombre de 40 caracteres entra en una línea con "ajustar al ancho"', function () {
    $a = Alumno::factory()->for($this->escuela)->create([
        'apellido' => 'Fernández de la Santísima Trinidad', 'nombre' => 'María José', 'sexo' => 'mujer',
    ]);
    expect(mb_strlen($a->apellidoNombre()))->toBeGreaterThanOrEqual(40);
    (new InscribirAlumno)($this->curso, $a);
    $this->curso->update(['tema_mujeres_id' => Tema::factory()->create([
        'escuela_id' => $this->escuela->id,
        'layout_portada' => ['hoja' => [], 'elementos' => [[
            'id' => 'e1', 'tipo' => 'campo', 'valor' => '{apellido_nombre}', 'x' => 150, 'y' => 70, 'ancho' => 130, 'alto' => 20, 'z' => 3,
            'estilo' => ['fuente' => 'Bungee', 'tamano' => 28, 'ajustar_ancho' => true],
        ]]],
    ])->id]);

    [$pdf] = generarReal($this->curso, TipoGeneracion::PortadasCurso);

    // El texto extraído queda en una sola línea (sin saltos dentro del nombre).
    $texto = trim($pdf->getPages()[0]->getText());
    expect($texto)->toContain('Fernández de la Santísima Trinidad, María José')
        ->and(substr_count($texto, "\n"))->toBe(0);
})->group('pdf');
