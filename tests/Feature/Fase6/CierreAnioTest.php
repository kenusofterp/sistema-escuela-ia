<?php

use App\Actions\InscribirAlumno;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Inscripcion;
use App\Models\User;
use Database\Seeders\TemasBaseSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TemasBaseSeeder::class);
    $this->escuela = Escuela::factory()->create();
    $this->directivo = User::factory()->directivo()->for($this->escuela)->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create([
        'user_id' => $this->maestra->id, 'anio_lectivo' => 2026, 'grado_id' => 1, 'division' => 'A', 'turno' => 'manana',
    ]);
    $this->alumno = function (string $apellido) {
        $a = Alumno::factory()->for($this->escuela)->create(['apellido' => $apellido, 'nombre' => 'X', 'sexo' => 'varon']);
        (new InscribirAlumno)($this->curso, $a);

        return $a;
    };
});

test('la maestra cierra el año y el curso queda de solo lectura, pero se puede reimprimir', function () {
    $a = ($this->alumno)('Alvarez');
    $this->actingAs($this->maestra);
    Volt::test('cursos.show', ['curso' => $this->curso])->assertSee('Cerrar año 2026')->assertSee('Agregar alumno');

    Volt::test('cursos.cierre-anio', ['curso' => $this->curso])->call('cerrar')->assertRedirect(route('cursos.show', $this->curso));
    $curso = $this->curso->fresh();
    expect($curso->cerrado())->toBeTrue()->and($curso->cerrado_por)->toBe($this->maestra->id);

    Volt::test('cursos.show', ['curso' => $curso])->assertSee('Año cerrado')->assertDontSee('Agregar alumno')
        ->call('quitar', $a->id)->assertForbidden();
    Volt::test('cobros.curso', ['curso' => $curso])->call('nuevoConcepto')->assertForbidden();
    $this->get(route('editor.show', [$curso, 'varon', 'portada']))->assertForbidden();
    expect($this->maestra->can('generar', $curso))->toBeTrue();

    // La maestra no lo puede reabrir; la dirección sí.
    Volt::test('cursos.cierre-anio', ['curso' => $curso])->call('reabrir')->assertForbidden();
    $this->actingAs($this->directivo);
    Volt::test('cursos.cierre-anio', ['curso' => $curso])->call('reabrir');
    expect($curso->fresh()->cerrado())->toBeFalse();
});

test('pasar de año deja a los que repiten en el mismo grado del año siguiente', function () {
    $a = ($this->alumno)('Alvarez');
    $repite = ($this->alumno)('Benitez');
    $seVa = ($this->alumno)('Castro');
    $this->actingAs($this->directivo);

    Volt::test('cursos.promover', ['curso' => $this->curso])
        ->set('pasan', [(string) $a->id])
        ->set('repiten', [(string) $repite->id])
        ->assertSee('Repite 1 alumno')
        ->set('maestraRepiten', $this->maestra->id)
        ->call('promover')->assertHasNoErrors();

    $nuevo = Curso::where('anio_lectivo', 2027)->where('grado_id', 2)->firstOrFail();
    $repitentes = Curso::where('anio_lectivo', 2027)->where('grado_id', 1)->where('division', 'A')->firstOrFail();

    expect($nuevo->inscripciones()->pluck('alumno_id')->all())->toBe([$a->id])
        ->and($repitentes->inscripciones()->pluck('alumno_id')->all())->toBe([$repite->id])
        ->and($repitentes->user_id)->toBe($this->maestra->id)
        ->and(Inscripcion::where('alumno_id', $seVa->id)->where('anio_lectivo', 2027)->exists())->toBeFalse()
        ->and($this->curso->inscripciones()->count())->toBe(3); // 2026 no cambia
});

test('si el curso de los que repiten ya existe, se suman ahí', function () {
    $repite = ($this->alumno)('Benitez');
    $existente = Curso::factory()->for($this->escuela)->create(['anio_lectivo' => 2027, 'grado_id' => 1, 'division' => 'A', 'turno' => 'manana']);
    $this->actingAs($this->directivo);

    Volt::test('cursos.promover', ['curso' => $this->curso])
        ->set('pasan', [])->set('repiten', [(string) $repite->id])
        ->assertSee('que ya existe')
        ->call('promover')->assertHasNoErrors();

    expect($existente->inscripciones()->pluck('alumno_id')->all())->toBe([$repite->id])
        ->and(Curso::where('anio_lectivo', 2027)->where('grado_id', 1)->count())->toBe(1);
});

test('la directora mira e imprime, pero no toca el contenido del curso', function () {
    $a = ($this->alumno)('Alvarez');
    $g = \App\Models\Generacion::create(['escuela_id' => $this->escuela->id, 'curso_id' => $this->curso->id, 'user_id' => $this->maestra->id,
        'anio_lectivo' => 2026, 'tipo' => 'completo', 'estado' => 'listo']);
    $this->actingAs($this->directivo);

    $this->get(route('cursos.show', $this->curso))->assertOk()->assertDontSee('Agregar alumno');
    expect($this->directivo->can('generar', $this->curso))->toBeTrue();

    Volt::test('cursos.show', ['curso' => $this->curso])->call('quitar', $a->id)->assertForbidden();
    Volt::test('cursos.foto-alumno', ['curso' => $this->curso])->set('alumnoId', $a->id)->call('quitarFoto')->assertForbidden();
    Volt::test('cursos.historial', ['curso' => $this->curso])->assertDontSeeHtml('wire:click="borrar(')->call('borrar', $g->id)->assertForbidden();
    $this->get(route('cursos.importar', $this->curso))->assertForbidden();
    $this->get(route('editor.show', [$this->curso, 'varon', 'portada']))->assertForbidden();

    // Borrar cursos: solo si no tienen alumnos.
    Volt::test('escuela.cursos')->call('borrar', $this->curso->id)->assertForbidden();
    $vacio = Curso::factory()->for($this->escuela)->create(['anio_lectivo' => 2026, 'grado_id' => 3]);
    Volt::test('escuela.cursos')->call('borrar', $vacio->id)->assertHasNoErrors();
    expect(Curso::find($vacio->id))->toBeNull()->and($this->curso->fresh()->inscripciones()->count())->toBe(1);
});
