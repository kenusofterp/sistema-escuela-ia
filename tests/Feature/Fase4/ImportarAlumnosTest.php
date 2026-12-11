<?php

use App\Actions\InscribirAlumno;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Volt\Volt;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function () {
    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'anio_lectivo' => 2027, 'grado_id' => 1, 'division' => 'A']);
    $this->otroCurso = Curso::factory()->for($this->escuela)->create(['anio_lectivo' => 2027, 'grado_id' => 1, 'division' => 'B']);
    $this->actingAs($this->maestra);
});

test('CSV con ";" y en Windows-1252 (como lo exporta Excel): vista previa con errores por fila', function () {
    $existente = Alumno::factory()->for($this->escuela)->create(['apellido' => 'Gómez', 'nombre' => 'Sofía', 'sexo' => 'mujer']);
    $enOtro = Alumno::factory()->for($this->escuela)->create(['apellido' => 'Ruiz', 'nombre' => 'Leo', 'sexo' => 'varon']);
    (new InscribirAlumno)($this->otroCurso, $enOtro);

    $csv = mb_convert_encoding(implode("\r\n", [
        'Apellido;Nombre;Sexo;Nombre en grilla',
        'Pérez;Juan Martín;V;Juanma',   // 2 nuevo
        'Gómez;Sofía;M;',                // 3 existente en la escuela
        ';Lucía;M;',                     // 4 sin apellido
        'Díaz;Pedro;X;',                 // 5 sexo inválido
        'Pérez;Juan Martín;V;',          // 6 repetido
        'Ruiz;Leo;V;',                   // 7 inscripto en otro curso
        ';;;',                           // vacía
        'Ibáñez;Ana;mujer;',             // 9 nuevo
    ]), 'Windows-1252', 'UTF-8');

    $c = Volt::test('cursos.importar', ['curso' => $this->curso])
        ->set('planilla', UploadedFile::fake()->createWithContent('alumnos.csv', $csv))
        ->call('previsualizar')
        ->assertHasNoErrors();

    $filas = collect($c->get('filas'))->keyBy('fila');
    expect($filas->map(fn ($f) => $f['estado'])->all())->toBe([
        2 => 'nuevo', 3 => 'existente', 4 => 'error', 5 => 'error', 6 => 'error', 7 => 'error', 9 => 'nuevo',
    ])
        ->and($filas[2]['apellido'])->toBe('Pérez')
        ->and($filas[2]['nombre_grilla'])->toBe('Juanma')
        ->and($filas[4]['mensaje'])->toContain('apellido')
        ->and($filas[5]['mensaje'])->toContain('V o M')
        ->and($filas[6]['mensaje'])->toContain('fila 2')
        ->and($filas[7]['mensaje'])->toContain('1° B');

    // Nada se guardó todavía.
    expect(Alumno::count())->toBe(2);

    $c->call('confirmar')->assertRedirect(route('cursos.show', $this->curso));
    expect($this->curso->inscriptosOrdenados()->map(fn ($i) => $i->alumno->apellidoNombre())->sort()->values()->all())
        ->toBe(['Gómez, Sofía', 'Ibáñez, Ana', 'Pérez, Juan Martín'])
        ->and(Alumno::count())->toBe(4) // Gómez se reutilizó
        ->and(Alumno::where('apellido', 'Pérez')->sole()->nombre_grilla)->toBe('Juanma');
});

test('Excel .xlsx sin encabezados usa el orden apellido, nombre, sexo', function () {
    $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
    $w = new Writer;
    $w->openToFile($path);
    $w->addRow(Row::fromValues(['Acosta', 'Bruno', 'v']));
    $w->addRow(Row::fromValues(['Bravo', 'Clara', 'F']));
    $w->close();

    $c = Volt::test('cursos.importar', ['curso' => $this->curso])
        ->set('planilla', UploadedFile::fake()->createWithContent('lista.xlsx', file_get_contents($path)))
        ->call('previsualizar')->assertHasNoErrors();
    expect(collect($c->get('filas'))->pluck('sexo')->all())->toBe(['varon', 'mujer']);

    $c->call('confirmar');
    expect($this->curso->inscripciones()->count())->toBe(2);
});

test('un archivo sin la columna sexo se rechaza con un mensaje claro', function () {
    Volt::test('cursos.importar', ['curso' => $this->curso])
        ->set('planilla', UploadedFile::fake()->createWithContent('a.csv', "apellido,nombre\nPérez,Juan\n"))
        ->call('previsualizar')
        ->assertHasErrors('planilla');
});

test('la vista previa no se puede manipular desde el navegador', function () {
    Volt::test('cursos.importar', ['curso' => $this->curso])
        ->set('filas', [['estado' => 'existente', 'alumno_id' => 999]]);
})->throws(CannotUpdateLockedPropertyException::class);

test('otra maestra no entra a importar en un curso ajeno', function () {
    $this->actingAs(User::factory()->maestra()->for($this->escuela)->create());
    expect($this->get(route('cursos.importar', $this->curso))->status())->toBeIn([403, 404]);
});
