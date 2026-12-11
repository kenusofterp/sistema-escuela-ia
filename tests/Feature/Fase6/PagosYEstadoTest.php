<?php

use App\Actions\Cobros\RegistrarPago;
use App\Enums\EstadoCuota;
use App\Models\AjusteAlumnoConcepto;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Gasto;
use App\Models\Pago;
use App\Models\User;
use App\Services\EstadoCuentaCurso;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15'));
    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'anio_lectivo' => 2026]);
    $this->actingAs($this->maestra);

    // Cooperadora $2000 de marzo a diciembre, vence el 10; carpeta $8000 que vence el 30/4.
    $this->coope = crearConcepto($this->curso, ['nombre' => 'Cooperadora', 'tipo' => 'mensual', 'monto' => 2000, 'mes_desde' => 3, 'mes_hasta' => 12, 'dia_vencimiento' => 10]);
    $this->carpeta = crearConcepto($this->curso, ['nombre' => 'Carpeta', 'monto' => 8000, 'vencimiento' => '2026-04-30']);
    $this->ana = inscribirAlumno($this->curso, ['apellido' => 'Alvarez', 'nombre' => 'Ana']);
    $this->beto = inscribirAlumno($this->curso, ['apellido' => 'Benitez', 'nombre' => 'Beto']);
});

function cuota($concepto, string $etiqueta)
{
    return $concepto->cuotas->firstWhere('etiqueta', $etiqueta);
}

test('sin pagos, las cuotas vencidas aparecen vencidas y las futuras pendientes', function () {
    $e = EstadoCuentaCurso::para($this->curso);

    expect($e->celdas[$this->ana->id][cuota($this->coope, 'Marzo')->id]['estado'])->toBe(EstadoCuota::Vencido)
        ->and($e->celdas[$this->ana->id][cuota($this->coope, 'Junio')->id]['estado'])->toBe(EstadoCuota::Vencido)
        ->and($e->celdas[$this->ana->id][cuota($this->coope, 'Julio')->id]['estado'])->toBe(EstadoCuota::Pendiente)
        // Marzo a junio (4 × 2000) + carpeta 8000 = 16000 vencido por alumno
        ->and($e->deudaAlumno($this->ana->id, soloVencido: true))->toBe(1600000)
        ->and($e->totales['morosos'])->toBe(2);
});

test('pago parcial, pago total y pagos que cubren varios meses', function () {
    pagar($this->curso, $this->ana, [cuota($this->carpeta, 'Única')->id => 300000]);
    pagar($this->curso, $this->ana, [
        cuota($this->coope, 'Marzo')->id => 200000,
        cuota($this->coope, 'Abril')->id => 200000,
        cuota($this->coope, 'Mayo')->id => 200000,
        cuota($this->coope, 'Junio')->id => 200000,
    ]);

    $e = EstadoCuentaCurso::para($this->curso);
    expect($e->celdas[$this->ana->id][cuota($this->carpeta, 'Única')->id])->toMatchArray(['pagado' => 300000, 'saldo' => 500000, 'estado' => EstadoCuota::Parcial])
        ->and($e->celdas[$this->ana->id][cuota($this->coope, 'Abril')->id]['estado'])->toBe(EstadoCuota::Pagado)
        ->and($e->morosos($this->coope->id))->toHaveCount(1) // solo Beto
        ->and($e->morosos($this->carpeta->id))->toHaveCount(2)
        ->and($e->resumenConceptos[$this->coope->id]['recaudado'])->toBe(800000);
});

test('no se puede cobrar más que el saldo de una cuota', function () {
    pagar($this->curso, $this->ana, [cuota($this->carpeta, 'Única')->id => 900000]);
})->throws(ValidationException::class);

test('no se puede cobrar una cuota de otro curso', function () {
    $otro = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id]);
    $ajeno = crearConcepto($otro);

    pagar($this->curso, $this->ana, [$ajeno->cuotas[0]->id => 1000]);
})->throws(ValidationException::class);

test('el reparto automático empieza por la cuota más vieja', function () {
    pagar($this->curso, $this->ana, [cuota($this->coope, 'Marzo')->id => 200000]);

    $r = RegistrarPago::distribuir(EstadoCuentaCurso::para($this->curso), $this->ana->id, $this->coope->id, 500000);

    expect($r['imputaciones'])->toBe([
        cuota($this->coope, 'Abril')->id => 200000,
        cuota($this->coope, 'Mayo')->id => 200000,
        cuota($this->coope, 'Junio')->id => 100000,
    ])->and($r['sobrante'])->toBe(0);
});

test('exento y monto propio', function () {
    AjusteAlumnoConcepto::create(['concepto_id' => $this->coope->id, 'alumno_id' => $this->ana->id, 'tipo' => 'exento']);
    AjusteAlumnoConcepto::create(['concepto_id' => $this->carpeta->id, 'alumno_id' => $this->beto->id, 'tipo' => 'monto', 'monto_centavos' => 400000]);

    $e = EstadoCuentaCurso::para($this->curso);
    expect($e->celdas[$this->ana->id][cuota($this->coope, 'Marzo')->id]['estado'])->toBe(EstadoCuota::Exento)
        ->and($e->celdas[$this->beto->id][cuota($this->carpeta, 'Única')->id]['debe'])->toBe(400000)
        // Esperado de la carpeta: 8000 (Ana) + 4000 (Beto)
        ->and($e->resumenConceptos[$this->carpeta->id]['esperado'])->toBe(1200000);
});

test('anular un pago deja la cuota otra vez pendiente', function () {
    $pago = pagar($this->curso, $this->ana, [cuota($this->carpeta, 'Única')->id => 800000]);

    Volt::test('cobros.curso', ['curso' => $this->curso])->call('anularPago', $pago->id);

    expect(Pago::count())->toBe(0)->and(Pago::withTrashed()->count())->toBe(1);
    $e = EstadoCuentaCurso::para($this->curso);
    expect($e->celdas[$this->ana->id][cuota($this->carpeta, 'Única')->id]['estado'])->toBe(EstadoCuota::Vencido);
});

test('la caja de un concepto descuenta sus gastos, y la del curso todos', function () {
    pagar($this->curso, $this->ana, [cuota($this->carpeta, 'Única')->id => 800000]);
    pagar($this->curso, $this->beto, [cuota($this->coope, 'Marzo')->id => 200000]);

    Volt::test('cobros.curso', ['curso' => $this->curso])
        ->call('nuevoGasto')
        ->set('g_descripcion', 'Carpetas')->set('g_monto', '5.000')->set('g_concepto_id', (string) $this->carpeta->id)
        ->call('guardarGasto')->assertHasNoErrors()
        ->call('nuevoGasto')
        ->set('g_descripcion', 'Tiza')->set('g_monto', '500')->set('g_categoria', 'Librería')
        ->call('guardarGasto')->assertHasNoErrors();

    $e = EstadoCuentaCurso::para($this->curso);
    expect(Gasto::count())->toBe(2)
        ->and($e->resumenConceptos[$this->carpeta->id]['caja'])->toBe(300000)
        ->and($e->totales['caja'])->toBe(1000000 - 550000)
        ->and($e->totales['gastos_sueltos'])->toBe(50000);
});

test('registrar pago desde el modal reparte el monto', function () {
    Volt::test('cobros.registrar-pago', ['curso' => $this->curso])
        ->call('abrir', $this->ana->id, $this->coope->id)
        ->set('monto', '3000')
        ->assertSet('reparto', [cuota($this->coope, 'Marzo')->id => '2000', cuota($this->coope, 'Abril')->id => '1000'])
        ->set('medio', 'efectivo')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertDispatched('cobros-actualizados');

    expect(Pago::sole()->total_centavos)->toBe(300000)->and(Pago::sole()->imputaciones)->toHaveCount(2);
});

test('la pestaña de morosos y el Excel', function () {
    pagar($this->curso, $this->ana, [cuota($this->carpeta, 'Única')->id => 800000]);

    Volt::test('cobros.curso', ['curso' => $this->curso])
        ->set('tab', 'morosos')->set('filtroConcepto', (string) $this->carpeta->id)
        ->assertViewHas('morosos', fn ($m) => count($m) === 1 && $m[0]['alumno']->is($this->beto))
        ->assertSee('Benitez')->assertDontSee('Alvarez, Ana');

    $this->get(route('cursos.cobros.morosos', $this->curso))
        ->assertOk()->assertDownload();
});

test('las pantallas cargan', function () {
    pagar($this->curso, $this->ana, [cuota($this->carpeta, 'Única')->id => 800000]);
    Gasto::create(['escuela_id' => $this->escuela->id, 'curso_id' => $this->curso->id, 'fecha' => '2026-05-01', 'descripcion' => 'Algo', 'monto_centavos' => 100]);

    $this->get(route('cobros.index'))->assertOk()->assertSee($this->curso->nombre());
    foreach (['conceptos', 'morosos', 'pagos', 'gastos'] as $tab) {
        $this->get(route('cursos.cobros', ['curso' => $this->curso, 'tab' => $tab]))->assertOk();
    }
    $this->get(route('cursos.cobros.concepto', [$this->curso, $this->coope]))->assertOk()->assertSee('Marzo');
    $this->get(route('cursos.cobros.alumno', [$this->curso, $this->ana]))->assertOk()->assertSee('Alvarez');
});
