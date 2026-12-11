<?php

use App\Actions\Cobros\GuardarExcepcion;
use App\Enums\EstadoCuota;
use App\Enums\TipoAjuste;
use App\Models\AjusteAlumnoConcepto;
use App\Models\AjusteAlumnoCuota;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use App\Services\EstadoCuentaCurso;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-09-20'));
    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'anio_lectivo' => 2026]);
    $this->actingAs($this->maestra);
    $this->coope = crearConcepto($this->curso, ['nombre' => 'Cooperadora', 'tipo' => 'mensual', 'monto' => 3000, 'mes_desde' => 3, 'mes_hasta' => 12, 'dia_vencimiento' => 10]);
    $this->nuevo = inscribirAlumno($this->curso, ['apellido' => 'Nuevo']);
    $this->cuota = fn (string $mes) => $this->coope->cuotas->firstWhere('etiqueta', $mes);
});

test('un alumno que entró en agosto no debe de marzo a julio', function () {
    $antes = $this->coope->cuotas->take(5)->pluck('id')->all(); // marzo a julio
    (new GuardarExcepcion)($this->coope, $this->nuevo, TipoAjuste::Exento, motivo: 'Entró en agosto', cuotaIds: $antes);

    $e = EstadoCuentaCurso::para($this->curso);
    expect($e->celdas[$this->nuevo->id][($this->cuota)('Marzo')->id]['estado'])->toBe(EstadoCuota::Exento)
        ->and($e->celdas[$this->nuevo->id][($this->cuota)('Julio')->id]['estado'])->toBe(EstadoCuota::Exento)
        ->and($e->celdas[$this->nuevo->id][($this->cuota)('Agosto')->id]['estado'])->toBe(EstadoCuota::Vencido)
        // debe agosto y septiembre vencidos
        ->and($e->deudaAlumno($this->nuevo->id, soloVencido: true))->toBe(600000)
        ->and($e->resumenExcepcion($this->nuevo->id, $this->coope->id))->toBe('Exento en 5 cuotas');
});

test('la excepción de una cuota pisa la del concepto', function () {
    AjusteAlumnoConcepto::create(['concepto_id' => $this->coope->id, 'alumno_id' => $this->nuevo->id, 'tipo' => 'monto', 'monto_centavos' => 150000]);
    AjusteAlumnoCuota::create(['cuota_id' => ($this->cuota)('Marzo')->id, 'alumno_id' => $this->nuevo->id, 'tipo' => 'exento']);

    $e = EstadoCuentaCurso::para($this->curso);
    expect($e->celdas[$this->nuevo->id][($this->cuota)('Marzo')->id]['debe'])->toBe(0)
        ->and($e->celdas[$this->nuevo->id][($this->cuota)('Abril')->id]['debe'])->toBe(150000);
});

test('pasar de "algunas cuotas" a "todas" reemplaza la excepción anterior', function () {
    $g = new GuardarExcepcion;
    $g($this->coope, $this->nuevo, TipoAjuste::Exento, cuotaIds: [($this->cuota)('Marzo')->id]);
    $g($this->coope, $this->nuevo, TipoAjuste::Monto, 100000);

    expect(AjusteAlumnoCuota::count())->toBe(0)
        ->and(AjusteAlumnoConcepto::sole()->monto_centavos)->toBe(100000);

    $g($this->coope, $this->nuevo, null);
    expect(AjusteAlumnoConcepto::count())->toBe(0);
});

test('no se aceptan cuotas de otro concepto', function () {
    $otro = crearConcepto($this->curso);
    (new GuardarExcepcion)($this->coope, $this->nuevo, TipoAjuste::Exento, cuotaIds: [$otro->cuotas[0]->id]);
})->throws(ValidationException::class);

test('desde la pantalla: atajo "entró en" y guardar solo en algunas cuotas', function () {
    Volt::test('cobros.concepto', ['curso' => $this->curso, 'concepto' => $this->coope])
        ->call('abrirAjuste', $this->nuevo->id)
        ->set('ajusteTipo', 'exento')
        ->set('ajusteAlcance', 'algunas')
        ->call('marcarAnterioresA', (string) ($this->cuota)('Agosto')->id)
        ->assertSet('ajusteCuotas', $this->coope->cuotas->take(5)->pluck('id')->map(fn ($i) => (string) $i)->all())
        ->set('ajusteMotivo', 'Entró en agosto')
        ->call('guardarAjuste')
        ->assertHasNoErrors()
        ->assertSee('Exento en 5 cuotas')
        // al volver a abrir, se ve como estaba
        ->call('abrirAjuste', $this->nuevo->id)
        ->assertSet('ajusteAlcance', 'algunas')
        ->assertSet('ajusteTipo', 'exento')
        ->assertSet('ajusteMotivo', 'Entró en agosto');

    expect(AjusteAlumnoCuota::count())->toBe(5)->and(AjusteAlumnoCuota::first()->motivo)->toBe('Entró en agosto');
});

test('"solo en algunas" sin marcar ninguna da error', function () {
    Volt::test('cobros.concepto', ['curso' => $this->curso, 'concepto' => $this->coope])
        ->call('abrirAjuste', $this->nuevo->id)
        ->set('ajusteTipo', 'exento')->set('ajusteAlcance', 'algunas')->set('ajusteCuotas', [])
        ->call('guardarAjuste')
        ->assertHasErrors('ajusteCuotas');
});

test('el directivo no puede cargar excepciones', function () {
    $this->actingAs(User::factory()->directivo()->for($this->escuela)->create());

    Volt::test('cobros.concepto', ['curso' => $this->curso, 'concepto' => $this->coope])
        ->call('abrirAjuste', $this->nuevo->id)
        ->assertForbidden();
});
