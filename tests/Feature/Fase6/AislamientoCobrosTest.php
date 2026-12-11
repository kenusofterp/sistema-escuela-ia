<?php

use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Pago;
use App\Models\User;
use App\Support\Archivos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('local');
    $this->escuelaA = Escuela::factory()->create();
    $this->escuelaB = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuelaA)->create();
    $this->otraMaestra = User::factory()->maestra()->for($this->escuelaA)->create();
    $this->directivo = User::factory()->directivo()->for($this->escuelaA)->create();
    $this->maestraB = User::factory()->maestra()->for($this->escuelaB)->create();
    $this->curso = Curso::factory()->for($this->escuelaA)->create(['user_id' => $this->maestra->id]);

    $this->actingAs($this->maestra);
    $this->concepto = crearConcepto($this->curso);
    $this->alumno = inscribirAlumno($this->curso);
    $this->pago = pagar($this->curso, $this->alumno, [$this->concepto->cuotas[0]->id => 100000],
        UploadedFile::fake()->createWithContent('transferencia.pdf', "%PDF-1.4\n%fake\n"));
});

test('el comprobante se guarda en el disco privado', function () {
    expect($this->pago->comprobante_path)->toStartWith("cobros/{$this->escuelaA->id}/{$this->curso->id}/")
        ->and($this->pago->comprobante_mime)->toBe('application/pdf');
    Storage::disk('local')->assertExists($this->pago->comprobante_path);
});

test('una foto de comprobante se re-codifica como JPG', function () {
    $pago = pagar($this->curso, $this->alumno, [$this->concepto->cuotas[0]->id => 1000], UploadedFile::fake()->image('ticket.png', 2600, 800));

    expect($pago->comprobante_mime)->toBe('image/jpeg')->and($pago->comprobante_path)->toEndWith('.jpg');
});

test('no se aceptan otros tipos de archivo', function () {
    Volt::test('cobros.registrar-pago', ['curso' => $this->curso])
        ->call('abrir', $this->alumno->id, $this->concepto->id)
        ->set('monto', '100')
        ->set('comprobante', UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))
        ->call('guardar')
        ->assertHasErrors('comprobante');
});

test('la maestra ve el comprobante con URL firmada', function () {
    $this->get(Archivos::comprobante($this->pago))->assertOk();
    $this->get("/archivos/pago/{$this->pago->id}")->assertForbidden(); // sin firma
});

test('otra maestra de la escuela no ve el comprobante ni el curso', function () {
    $url = Archivos::comprobante($this->pago);
    $this->actingAs($this->otraMaestra);

    $this->get($url)->assertForbidden();
    $this->get(route('cursos.cobros', $this->curso))->assertForbidden();
    $this->get(route('cursos.cobros.morosos', $this->curso))->assertForbidden();
});

test('alguien de otra escuela recibe 404', function () {
    $url = Archivos::comprobante($this->pago);
    $this->actingAs($this->maestraB);

    $this->get($url)->assertNotFound();
    $this->get(route('cursos.cobros', $this->curso))->assertNotFound();
});

test('el directivo ve los cobros pero no los modifica', function () {
    $this->actingAs($this->directivo);

    $this->get(route('cursos.cobros', $this->curso))->assertOk();
    $this->get(Archivos::comprobante($this->pago))->assertOk();

    Volt::test('cobros.curso', ['curso' => $this->curso])
        ->call('anularPago', $this->pago->id)
        ->assertForbidden();
    expect(Pago::count())->toBe(1);
});

test('la maestra solo ve sus cursos en la lista de cobros', function () {
    $ajeno = Curso::factory()->for($this->escuelaA)->create(['user_id' => $this->otraMaestra->id]);

    Volt::test('cobros.index')
        ->assertViewHas('cursos', fn ($c) => $c->pluck('id')->all() === [$this->curso->id]);
});

test('un curso archivado queda de solo lectura', function () {
    $this->curso->update(['archivado_at' => now()]);

    $this->get(route('cursos.cobros', $this->curso))->assertOk();
    Volt::test('cobros.curso', ['curso' => $this->curso])->call('nuevoConcepto')->assertForbidden();
});

test('la maestra no puede tocar un concepto de otro curso desde su pantalla', function () {
    $otroCurso = Curso::factory()->for($this->escuelaA)->create(['user_id' => $this->otraMaestra->id]);
    $this->actingAs($this->otraMaestra);
    $ajeno = crearConcepto($otroCurso);
    $this->actingAs($this->maestra);

    Volt::test('cobros.curso', ['curso' => $this->curso])->call('archivarConcepto', $ajeno->id)->assertNotFound();
    $this->get(route('cursos.cobros.concepto', [$this->curso, $ajeno]))->assertNotFound();
});
