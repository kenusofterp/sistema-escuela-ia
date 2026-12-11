<?php

use App\Actions\InscribirAlumno;
use App\Enums\Sexo;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Inscripcion;
use App\Models\User;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'anio_lectivo' => 2026]);
    $this->actingAs($this->maestra);
});

test('no se puede guardar un alumno sin sexo', function () {
    Volt::test('cursos.show', ['curso' => $this->curso])
        ->call('nuevo')
        ->set('apellido', 'Frias')->set('nombre', 'Amira Joselin')
        ->call('guardar')
        ->assertHasErrors('sexo');

    expect(Alumno::count())->toBe(0);
});

test('la maestra carga un alumno y queda inscripto en el año del curso', function () {
    Volt::test('cursos.show', ['curso' => $this->curso])
        ->call('nuevo')
        ->set('apellido', ' Frias ')->set('nombre', 'Amira  Joselin')->set('sexo', 'mujer')
        ->call('guardar')
        ->assertHasNoErrors();

    $alumno = Alumno::sole();
    expect($alumno->apellido)->toBe('Frias')
        ->and($alumno->nombre)->toBe('Amira Joselin')
        ->and($alumno->nombreGrilla())->toBe('Amira')
        ->and($alumno->sexo)->toBe(Sexo::Mujer)
        ->and($alumno->escuela_id)->toBe($this->escuela->id)
        ->and(Inscripcion::sole()->only('curso_id', 'anio_lectivo'))->toBe(['curso_id' => $this->curso->id, 'anio_lectivo' => 2026]);
});

test('un alumno no puede estar en dos cursos el mismo año', function () {
    $otro = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'anio_lectivo' => 2026]);
    $alumno = Alumno::factory()->for($this->escuela)->create();
    (new InscribirAlumno)($otro, $alumno);

    Volt::test('cursos.show', ['curso' => $this->curso])
        ->call('inscribirExistente', $alumno->id)
        ->assertHasErrors('alumno');
});

test('orden alfabético por apellido dentro de cada sexo', function () {
    foreach ([['Zapata', 'varon'], ['Acosta', 'varon'], ['Benítez', 'mujer'], ['Aguirre', 'mujer']] as [$ap, $sx]) {
        (new InscribirAlumno)($this->curso, Alumno::factory()->for($this->escuela)->create(['apellido' => $ap, 'sexo' => $sx]));
    }

    expect($this->curso->inscriptosOrdenados(Sexo::Varon)->pluck('alumno.apellido')->all())->toBe(['Acosta', 'Zapata'])
        ->and($this->curso->inscriptosOrdenados(Sexo::Mujer)->pluck('alumno.apellido')->all())->toBe(['Aguirre', 'Benítez']);
});

test('otra maestra no puede cargar alumnos en un curso ajeno', function () {
    $otra = User::factory()->maestra()->for($this->escuela)->create();
    $this->actingAs($otra);

    Volt::test('cursos.show', ['curso' => $this->curso])->assertForbidden();
});

test('el sexo se lee de V/M en planillas', function () {
    expect(Sexo::desdeTexto('V'))->toBe(Sexo::Varon)
        ->and(Sexo::desdeTexto('m'))->toBe(Sexo::Mujer)
        ->and(Sexo::desdeTexto('Varón'))->toBe(Sexo::Varon)
        ->and(Sexo::desdeTexto('x'))->toBeNull();
});
