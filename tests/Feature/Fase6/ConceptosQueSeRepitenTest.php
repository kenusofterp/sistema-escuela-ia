<?php

use App\Actions\PromoverCurso;
use App\Models\AjusteAlumnoConcepto;
use App\Models\ConceptoCobro;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->directivo = User::factory()->directivo()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'anio_lectivo' => 2026, 'grado_id' => 1, 'division' => 'A']);
    $this->actingAs($this->maestra);

    $this->coope = crearConcepto($this->curso, ['nombre' => 'Cooperadora', 'tipo' => 'mensual', 'monto' => 3000, 'mes_desde' => 3, 'mes_hasta' => 12, 'dia_vencimiento' => 10, 'se_repite' => true]);
    $this->seguro = crearConcepto($this->curso, ['nombre' => 'Seguro escolar', 'monto' => 2000, 'vencimiento' => '2026-04-30', 'se_repite' => true]);
    $this->granja = crearConcepto($this->curso, ['nombre' => 'Salida a la granja', 'monto' => 6500, 'vencimiento' => '2026-10-15']);
    $this->alumno = inscribirAlumno($this->curso);
    AjusteAlumnoConcepto::create(['concepto_id' => $this->coope->id, 'alumno_id' => $this->alumno->id, 'tipo' => 'exento']);
    pagar($this->curso, $this->alumno, [$this->seguro->cuotas[0]->id => 200000]);
});

function promover(Curso $curso, User $quien, bool $copiarCobros = true): Curso
{
    return app(PromoverCurso::class)($curso, [
        'anio_lectivo' => 2027, 'grado_id' => 2, 'division' => 'A', 'turno' => $curso->turno->value, 'user_id' => $curso->user_id,
    ], $quien, copiarCobros: $copiarCobros);
}

test('la maestra marca un concepto como de todos los años', function () {
    Volt::test('cobros.curso', ['curso' => $this->curso])
        ->call('nuevoConcepto')
        ->set('nombre', 'Biblioteca')->set('monto', '500')->set('se_repite', true)
        ->call('guardarConcepto')->assertHasNoErrors()
        ->call('editarConcepto', $this->granja->id)->assertSet('se_repite', false);

    expect(ConceptoCobro::where('nombre', 'Biblioteca')->sole()->se_repite)->toBeTrue();
});

test('al pasar de año se copian solo los conceptos de todos los años, con las fechas corridas', function () {
    $this->actingAs($this->directivo);
    $nuevo = promover($this->curso, $this->directivo);

    $conceptos = $nuevo->conceptosCobro()->with('cuotas', 'ajustes')->get()->keyBy('nombre');
    expect($conceptos->keys()->all())->toEqualCanonicalizing(['Cooperadora', 'Seguro escolar'])
        ->and($conceptos['Cooperadora']->se_repite)->toBeTrue()
        ->and($conceptos['Cooperadora']->cuotas)->toHaveCount(10)
        ->and($conceptos['Cooperadora']->cuotas->first()->vencimiento->toDateString())->toBe('2027-03-10')
        ->and($conceptos['Seguro escolar']->cuotas->first()->vencimiento->toDateString())->toBe('2027-04-30')
        ->and($conceptos['Cooperadora']->ajustes)->toBeEmpty()           // las excepciones no pasan
        ->and($nuevo->pagos()->count())->toBe(0);                          // ni los pagos
});

test('al pasar de año se puede no copiar los cobros', function () {
    $this->actingAs($this->directivo);

    expect(promover($this->curso, $this->directivo, copiarCobros: false)->conceptosCobro()->count())->toBe(0);
});

test('un concepto archivado no pasa de año', function () {
    $this->seguro->update(['archivado_at' => now()]);
    $this->actingAs($this->directivo);

    expect(promover($this->curso, $this->directivo)->conceptosCobro()->pluck('nombre')->all())->toBe(['Cooperadora']);
});

test('la pantalla de pasar de año ofrece copiar los cobros', function () {
    $this->actingAs($this->directivo);

    Volt::test('cursos.promover', ['curso' => $this->curso])
        ->assertSee('Copiar los cobros que se repiten todos los años: Cooperadora, Seguro escolar');
});

test('en un curso nuevo la maestra trae los conceptos del año anterior', function () {
    $nuevo = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'anio_lectivo' => 2027]);
    crearConcepto($nuevo, ['nombre' => 'Seguro escolar', 'monto' => 2500]); // ya lo tiene: no se duplica

    Volt::test('cobros.curso', ['curso' => $nuevo])
        ->assertViewHas('delAnioAnterior', fn ($x) => $x->count() === 1 && $x[0]['conceptos']->pluck('nombre')->all() === ['Cooperadora'])
        ->assertSee('se cobraba todos los años: Cooperadora')
        ->call('traerRepetidos', $this->curso->id)
        ->assertSet('aviso', fn ($a) => str_contains($a, 'Cooperadora'))
        ->assertViewHas('delAnioAnterior', fn ($x) => $x->isEmpty());

    expect($nuevo->conceptosCobro()->pluck('nombre')->sort()->values()->all())->toBe(['Cooperadora', 'Seguro escolar'])
        ->and($nuevo->conceptosCobro()->where('nombre', 'Seguro escolar')->sole()->monto_centavos)->toBe(250000);
});

test('no se pueden traer conceptos de un curso de otra maestra', function () {
    $otra = User::factory()->maestra()->for($this->escuela)->create();
    $suyo = Curso::factory()->for($this->escuela)->create(['user_id' => $otra->id, 'anio_lectivo' => 2027]);
    $this->actingAs($otra);

    Volt::test('cobros.curso', ['curso' => $suyo])
        ->assertViewHas('delAnioAnterior', fn ($x) => $x->isEmpty())
        ->call('traerRepetidos', $this->curso->id)
        ->assertForbidden();
});

test('las fechas mal escritas se rechazan con un mensaje claro', function () {
    Volt::test('cobros.curso', ['curso' => $this->curso])
        ->call('nuevoConcepto')
        ->set('nombre', 'Acto')->set('monto', '100')->set('vencimiento', 'invalida')
        ->call('guardarConcepto')
        ->assertHasErrors(['vencimiento' => 'Escribí la fecha como dd/mm/aaaa.']);
});
