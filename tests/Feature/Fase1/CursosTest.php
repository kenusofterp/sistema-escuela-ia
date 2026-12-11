<?php

use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Volt\Volt;

test('el directivo crea un curso en el año elegido', function () {
    $escuela = Escuela::factory()->create();
    $directivo = User::factory()->directivo()->for($escuela)->create();
    $maestra = User::factory()->maestra()->for($escuela)->create();

    $this->actingAs($directivo);
    session(['anio_lectivo' => 2027]);

    Volt::test('escuela.cursos')
        ->set('grado_id', 1)->set('division', 'a')->set('turno', 'manana')->set('user_id', $maestra->id)
        ->call('guardar')
        ->assertHasNoErrors();

    $curso = Curso::sole();
    expect($curso->anio_lectivo)->toBe(2027)
        ->and($curso->division)->toBe('A')
        ->and($curso->escuela_id)->toBe($escuela->id)
        ->and($curso->user_id)->toBe($maestra->id);
});

test('se puede crear un curso de jardín (grado 0)', function () {
    $escuela = Escuela::factory()->create();
    $directivo = User::factory()->directivo()->for($escuela)->create();

    $this->actingAs($directivo);
    Volt::test('escuela.cursos')
        ->assertSee('Jardín')
        ->set('grado_id', 0)->set('division', 'a')->set('turno', 'manana')
        ->call('guardar')
        ->assertHasNoErrors();

    $curso = Curso::sole();
    expect($curso->grado_id)->toBe(0)
        ->and($curso->nombre())->toBe('Jardín A');
});

test('no se puede repetir grado, división y turno en el mismo año', function () {
    $escuela = Escuela::factory()->create();
    $directivo = User::factory()->directivo()->for($escuela)->create();
    Curso::factory()->for($escuela)->create(['anio_lectivo' => now()->year, 'grado_id' => 1, 'division' => 'A', 'turno' => 'manana']);

    $this->actingAs($directivo);
    Volt::test('escuela.cursos')
        ->set('grado_id', 1)->set('division', 'A')->set('turno', 'manana')
        ->call('guardar')
        ->assertHasErrors('division');

    // y la base lo garantiza aunque se saltee la validación
    expect(fn () => Curso::create(['escuela_id' => $escuela->id, 'anio_lectivo' => now()->year, 'grado_id' => 1, 'division' => 'A', 'turno' => 'manana']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('una maestra puede tener varios cursos el mismo año', function () {
    $escuela = Escuela::factory()->create();
    $maestra = User::factory()->maestra()->for($escuela)->create();
    Curso::factory()->for($escuela)->create(['user_id' => $maestra->id, 'grado_id' => 1, 'division' => 'A', 'turno' => 'manana']);
    Curso::factory()->for($escuela)->create(['user_id' => $maestra->id, 'grado_id' => 1, 'division' => 'B', 'turno' => 'tarde']);

    $this->actingAs($maestra);
    Volt::test('cursos.index')->assertSee('1° A')->assertSee('1° B');
});

test('el selector de año cambia el año de la sesión', function () {
    $maestra = User::factory()->maestra()->create();
    $this->actingAs($maestra);

    Volt::test('selector-anio')->set('anio', now()->year - 1)->assertDispatched('anio-cambiado');
    expect(session('anio_lectivo'))->toBe(now()->year - 1);
});
