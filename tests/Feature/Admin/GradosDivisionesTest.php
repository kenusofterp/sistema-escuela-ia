<?php

use App\Models\Curso;
use App\Models\Division;
use App\Models\Escuela;
use App\Models\Grado;
use App\Models\User;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->admin = User::factory()->superadmin()->create();
    $this->escuela = Escuela::factory()->create();
});

test('arranca con Jardín y 1° a 7°, y divisiones A a D', function () {
    expect(Grado::ordenados()->pluck('nombre')->all())->toBe(['Jardín', '1°', '2°', '3°', '4°', '5°', '6°', '7°'])
        ->and(Division::ordenadas()->pluck('nombre')->all())->toBe(['A', 'B', 'C', 'D']);
});

test('solo el administrador entra a la pantalla', function () {
    $this->actingAs($this->admin)->get(route('admin.grados-divisiones'))->assertOk()->assertSee('Grados y divisiones');
    $directivo = User::factory()->directivo()->for($this->escuela)->create();
    $this->actingAs($directivo)->get(route('admin.grados-divisiones'))->assertForbidden();
});

test('el admin agrega un grado y una división, y aparecen al crear un curso', function () {
    $this->actingAs($this->admin);
    Volt::test('admin.grados-divisiones')
        ->call('nuevoGrado')->set('gradoNombre', 'Sala de 5')->set('gradoOrden', -1)->call('guardarGrado')->assertHasNoErrors()
        ->call('nuevaDivision')->set('divisionNombre', 'Roja')->call('guardarDivision')->assertHasNoErrors()
        ->call('nuevaDivision')->set('divisionNombre', 'roja')->call('guardarDivision')->assertHasNoErrors() // sin distinguir mayúsculas…
        ->call('nuevaDivision')->set('divisionNombre', 'Roja')->call('guardarDivision')->assertHasErrors('divisionNombre'); // …pero no repetida exacta

    $sala = Grado::where('nombre', 'Sala de 5')->sole();
    expect(Grado::ordenados()->first()->is($sala))->toBeTrue();

    $c = Volt::test('admin.escuela', ['escuela' => $this->escuela])->set('pestana', 'cursos')
        ->call('nuevoCurso')->assertSee('Sala de 5')->assertSee('Roja')
        ->set('grado_id', $sala->id)->set('division', 'Roja')->set('turno', 'manana')->call('guardarCurso')->assertHasNoErrors();

    expect(Curso::where('escuela_id', $this->escuela->id)->sole()->nombre())->toBe('Sala de 5 Roja');

    // Una división que no está en la lista no se acepta.
    $c->call('nuevoCurso')->set('grado_id', 1)->set('division', 'Z')->set('turno', 'manana')->call('guardarCurso')->assertHasErrors('division');
});

test('pasar de año va al grado que sigue en el orden de la lista', function () {
    $sala = Grado::create(['nombre' => 'Sala de 5', 'orden' => -1]);
    $curso = Curso::factory()->for($this->escuela)->create(['grado_id' => $sala->id, 'division' => 'A']);
    $directivo = User::factory()->directivo()->for($this->escuela)->create();

    $this->actingAs($directivo);
    Volt::test('cursos.promover', ['curso' => $curso])->assertSet('grado_id', 0); // Jardín
});

test('no se borra un grado en uso; al renombrarlo cambia en los cursos', function () {
    $curso = Curso::factory()->for($this->escuela)->create(['grado_id' => 1, 'division' => 'A']);
    $this->actingAs($this->admin);

    Volt::test('admin.grados-divisiones')
        ->call('borrarGrado', 1)->assertHasErrors('grados')
        ->call('editarGrado', 1)->set('gradoNombre', 'Primero')->call('guardarGrado')->assertHasNoErrors();

    expect(Grado::find(1))->not->toBeNull()
        ->and($curso->fresh()->nombre())->toBe('Primero A');
});

test('renombrar una división la cambia en los cursos; borrarla no los toca', function () {
    $curso = Curso::factory()->for($this->escuela)->create(['grado_id' => 1, 'division' => 'B']);
    $b = Division::where('nombre', 'B')->sole();
    $this->actingAs($this->admin);

    Volt::test('admin.grados-divisiones')
        ->call('editarDivision', $b->id)->set('divisionNombre', 'Azul')->call('guardarDivision')->assertHasNoErrors();
    expect($curso->fresh()->division)->toBe('Azul');

    Volt::test('admin.grados-divisiones')->call('borrarDivision', $b->id);
    expect(Division::where('nombre', 'Azul')->exists())->toBeFalse()
        ->and($curso->fresh()->division)->toBe('Azul');

    // El curso se sigue pudiendo editar con su división de antes.
    $directivo = User::factory()->directivo()->for($this->escuela)->create();
    $this->actingAs($directivo);
    Volt::test('escuela.cursos')->call('editar', $curso->id)->assertSee('Azul')
        ->set('turno', 'tarde')->call('guardar')->assertHasNoErrors();
    expect($curso->fresh()->turno->value)->toBe('tarde');
});
