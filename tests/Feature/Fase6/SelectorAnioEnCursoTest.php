<?php

use App\Models\Curso;
use App\Models\User;
use Livewire\Volt\Volt;

it('al cambiar de año dentro de un curso de otro año vuelve a la lista de cursos', function () {
    $curso = Curso::factory()->create(['anio_lectivo' => now()->year]);

    $c = Volt::test('selector-anio')->set('anioDelCurso', $curso->anio_lectivo);
    $c->set('anio', now()->year + 1)->assertRedirect(route('cursos.index'));
});

it('si no se está en un curso solo cambia el año', function () {
    Volt::test('selector-anio')->set('anio', now()->year + 1)->assertNoRedirect();
    expect(session('anio_lectivo'))->toBe(now()->year + 1);
});
