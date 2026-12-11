<?php

use App\Actions\Cobros\DuplicarConcepto;
use App\Actions\Cobros\GuardarConcepto;
use App\Models\ConceptoCobro;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use App\Support\Dinero;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'anio_lectivo' => 2026]);
    $this->actingAs($this->maestra);
});

test('un concepto de pago único tiene una cuota con su vencimiento', function () {
    $c = crearConcepto($this->curso, ['nombre' => 'Carpeta', 'monto' => 8000, 'vencimiento' => '2026-04-30']);

    expect($c->cuotas)->toHaveCount(1)
        ->and($c->cuotas[0]->monto_centavos)->toBe(800000)
        ->and($c->cuotas[0]->vencimiento->toDateString())->toBe('2026-04-30');
});

test('un concepto mensual genera una cuota por mes del año del curso', function () {
    $c = crearConcepto($this->curso, ['nombre' => 'Cooperadora', 'tipo' => 'mensual', 'monto' => 2000, 'mes_desde' => 3, 'mes_hasta' => 12, 'dia_vencimiento' => 31]);

    expect($c->cuotas)->toHaveCount(10)
        ->and($c->cuotas->first()->etiqueta)->toBe('Marzo')
        ->and($c->cuotas->first()->vencimiento->toDateString())->toBe('2026-03-31')
        ->and($c->cuotas->firstWhere('etiqueta', 'Abril')->vencimiento->toDateString())->toBe('2026-04-30') // día 31 → último del mes
        ->and($c->cuotas->last()->etiqueta)->toBe('Diciembre');
});

test('al cambiar el monto mensual se actualizan solo las cuotas que no se tocaron a mano', function () {
    $c = crearConcepto($this->curso, ['tipo' => 'mensual', 'monto' => 2000, 'mes_desde' => 3, 'mes_hasta' => 5]);
    $c->cuotas->firstWhere('etiqueta', 'Abril')->update(['monto_centavos' => 100000]);

    $c = (new GuardarConcepto)($this->curso, [
        'nombre' => 'Cooperadora', 'tipo' => 'mensual', 'monto_centavos' => 250000, 'mes_desde' => 3, 'mes_hasta' => 6, 'dia_vencimiento' => 10,
    ], $c);

    expect($c->cuotas->pluck('monto_centavos', 'etiqueta')->all())
        ->toBe(['Marzo' => 250000, 'Abril' => 100000, 'Mayo' => 250000, 'Junio' => 250000]);
});

test('no se pueden quitar meses que ya tienen pagos', function () {
    $c = crearConcepto($this->curso, ['tipo' => 'mensual', 'monto' => 2000, 'mes_desde' => 3, 'mes_hasta' => 5]);
    $alumno = inscribirAlumno($this->curso);
    pagar($this->curso, $alumno, [$c->cuotas->last()->id => 200000]);

    (new GuardarConcepto)($this->curso, [
        'nombre' => 'Cooperadora', 'tipo' => 'mensual', 'monto_centavos' => 200000, 'mes_desde' => 3, 'mes_hasta' => 4,
    ], $c);
})->throws(ValidationException::class);

test('la maestra crea un concepto desde la pantalla', function () {
    Volt::test('cobros.curso', ['curso' => $this->curso])
        ->call('nuevoConcepto')
        ->set('nombre', 'Salida a la granja')
        ->set('monto', '12.500,50')
        ->set('vencimiento', '2026-10-15')
        ->call('guardarConcepto')
        ->assertHasNoErrors();

    $c = ConceptoCobro::sole();
    expect($c->monto_centavos)->toBe(1250050)->and($c->cuotas()->count())->toBe(1);
});

test('el monto se valida', function () {
    Volt::test('cobros.curso', ['curso' => $this->curso])
        ->call('nuevoConcepto')
        ->set('nombre', 'X')->set('monto', 'mucho')
        ->call('guardarConcepto')
        ->assertHasErrors('monto');
});

test('duplicar al curso del año siguiente corre las fechas', function () {
    $c = crearConcepto($this->curso, ['tipo' => 'mensual', 'monto' => 2000, 'mes_desde' => 3, 'mes_hasta' => 4]);
    $nuevo = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'anio_lectivo' => 2027]);

    $copia = (new DuplicarConcepto)($c->load('cuotas', 'curso'), $nuevo);

    expect($copia->curso_id)->toBe($nuevo->id)
        ->and($copia->cuotas()->first()->vencimiento->toDateString())->toBe('2027-03-10');
});

test('no se borra un concepto con pagos', function () {
    $c = crearConcepto($this->curso);
    pagar($this->curso, inscribirAlumno($this->curso), [$c->cuotas[0]->id => 100000]);

    Volt::test('cobros.curso', ['curso' => $this->curso])
        ->call('borrarConcepto', $c->id)
        ->assertHasErrors('concepto');

    expect(ConceptoCobro::count())->toBe(1);
});

test('Dinero interpreta los formatos habituales', function (string $txt, ?int $centavos) {
    expect(Dinero::aCentavos($txt))->toBe($centavos);
})->with([
    ['1500', 150000], ['1.500', 150000], ['1.500,50', 150050], ['1500,5', 150050], ['1500.50', 150050],
    ['$ 2.000', 200000], ['1,234.56', 123456], ['12.345.678', 1234567800], ['abc', null], ['', null], ['1,234', null],
]);

test('Dinero formatea en pesos', function () {
    expect(Dinero::formato(150000))->toBe('$ 1.500')
        ->and(Dinero::formato(150050))->toBe('$ 1.500,50')
        ->and(Dinero::formato(-5000))->toBe('-$ 50');
});
