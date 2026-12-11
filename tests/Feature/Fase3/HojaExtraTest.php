<?php

use App\Actions\InscribirAlumno;
use App\Contracts\PdfRenderer;
use App\Enums\Sexo;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Generacion;
use App\Models\Tema;
use App\Models\User;
use Database\Seeders\TemasBaseSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Fakes\PdfRendererFalso;

beforeEach(function () {
    Storage::fake('local');
    $this->pdf = new PdfRendererFalso;
    $this->app->instance(PdfRenderer::class, $this->pdf);
    $this->seed(TemasBaseSeeder::class);

    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'grado_id' => 1, 'division' => 'A']);

    $this->inscribir = function (string $apellido, string $sexo) {
        $a = Alumno::factory()->for($this->escuela)->create(['apellido' => $apellido, 'nombre' => 'X', 'sexo' => $sexo]);
        (new InscribirAlumno)($this->curso, $a);

        return $a;
    };
    $this->layoutTexto = fn (string $texto, array $mas = []) => ['hoja' => ['fondo' => ['color' => '#ffffff']], 'elementos' => [
        ['id' => 't', 'tipo' => 'texto', 'x' => 10, 'y' => 10, 'ancho' => 100, 'alto' => 20, 'valor' => $texto],
        ...$mas,
    ]];

    /** Crea la hoja extra de un sexo desde el editor, como lo haría la maestra. */
    $this->crearExtra = function (string $sexo = 'varon', array $mas = []) {
        $this->actingAs($this->maestra)->get(route('editor.show', [$this->curso, $sexo, 'extra']))->assertOk();
        $tema = Tema::withoutGlobalScopes()->findOrFail($this->curso->fresh()->temaIdPara(Sexo::from($sexo)));

        return $this->postJson(route('editor.guardar', $tema), ['variante' => 'extra', 'layout' => ($this->layoutTexto)('EXTRA-'.$sexo, $mas)]);
    };

    /** Describe las páginas del último PDF: apellido, "grupal" o "extra-<sexo>". */
    $this->describir = fn () => collect($this->pdf->paginas())->map(function ($p) {
        $extra = collect($p['layout']['elementos'])->first(fn ($e) => str_starts_with($e['valor'] ?? '', 'EXTRA-'));

        return $extra['valor'] ?? ($p['campos']['{apellido}'] ?: 'grupal');
    })->all();
});

test('sin hoja extra, el PDF sale como siempre', function () {
    ($this->inscribir)('Varon A', 'varon');
    $this->actingAs($this->maestra);
    Volt::test('cursos.disenos', ['curso' => $this->curso->fresh()])->assertSee('Sin hoja extra')->assertSee('Crear');
    Volt::test('cursos.generar', ['curso' => $this->curso->fresh()])->call('generar', 'completo');

    expect(($this->describir)())->toBe(['Varon A', 'grupal']);
});

test('la hoja extra sale una sola vez por sexo, al final de "Todo el curso"', function () {
    ($this->inscribir)('Varon B', 'varon');
    ($this->inscribir)('Mujer A', 'mujer');
    ($this->inscribir)('Varon A', 'varon');
    ($this->crearExtra)('varon')->assertOk();
    ($this->crearExtra)('mujer')->assertOk();

    Volt::test('cursos.generar', ['curso' => $this->curso->fresh()])->call('generar', 'completo');

    expect(($this->describir)())->toBe(['Varon A', 'Varon B', 'Mujer A', 'grupal', 'grupal', 'EXTRA-varon', 'EXTRA-mujer'])
        ->and(Generacion::sole()->cantidad_hojas)->toBe(7);
});

test('"Hojas grupales" también la lleva; las portadas y el ZIP no', function () {
    ($this->inscribir)('Varon A', 'varon');
    ($this->inscribir)('Varon B', 'varon');
    ($this->crearExtra)('varon')->assertOk();

    $generar = Volt::test('cursos.generar', ['curso' => $this->curso->fresh()])->assertSee('+ hoja extra');
    $generar->call('generar', 'grupales');
    expect(($this->describir)())->toBe(['grupal', 'EXTRA-varon']);

    $generar->call('generar', 'portadas_curso');
    expect(($this->describir)())->toBe(['Varon A', 'Varon B']);

    $antes = count($this->pdf->htmls);
    $generar->call('generar', 'zip');
    expect(count($this->pdf->htmls) - $antes)->toBe(2)  // un PDF por alumno
        ->and(($this->describir)())->toBe(['Varon B']);  // de una sola hoja
});

test('no sale la hoja extra de un sexo sin alumnos', function () {
    ($this->inscribir)('Varon A', 'varon');
    ($this->crearExtra)('mujer')->assertOk();

    Volt::test('cursos.generar', ['curso' => $this->curso->fresh()])->call('generar', 'completo');

    expect(($this->describir)())->toBe(['Varon A', 'grupal']);
});

test('la hoja extra no acepta la foto del alumno ni la grilla', function () {
    $foto = ['id' => 'f', 'tipo' => 'foto_alumno', 'x' => 150, 'y' => 40, 'ancho' => 60, 'alto' => 80];
    $grilla = ['id' => 'g', 'tipo' => 'grilla', 'x' => 0, 'y' => 0, 'ancho' => 100, 'alto' => 100];

    ($this->crearExtra)('varon', [$foto])->assertUnprocessable();
    ($this->crearExtra)('varon', [$grilla])->assertUnprocessable();
});

test('vista previa de la hoja extra, en Diseños y en Generar', function () {
    ($this->inscribir)('Varon A', 'varon');
    ($this->crearExtra)('varon')->assertOk();

    $this->get(route('cursos.vista-previa', [$this->curso, 'hoja' => 'diseno', 'sexo' => 'varon', 'variante' => 'extra']))
        ->assertOk()->assertSee('EXTRA-varon');
    Volt::test('cursos.generar', ['curso' => $this->curso->fresh()])->assertSee('Hoja extra varones')
        ->set('hoja', 'extra:varon')->assertSee('hoja=extra');
    $this->get(route('cursos.vista-previa', [$this->curso, 'hoja' => 'extra', 'sexo' => 'varon']))
        ->assertOk()->assertSee('EXTRA-varon');
});

test('quitar la hoja extra', function () {
    ($this->inscribir)('Varon A', 'varon');
    ($this->crearExtra)('varon')->assertOk();

    Volt::test('cursos.disenos', ['curso' => $this->curso->fresh()])->call('quitarExtra', 'varon');

    Volt::test('cursos.generar', ['curso' => $this->curso->fresh()])->call('generar', 'completo');
    expect(($this->describir)())->toBe(['Varon A', 'grupal']);
});

test('copiar el diseño a otro curso se lleva la hoja extra', function () {
    ($this->crearExtra)('varon')->assertOk();
    $tema = Tema::withoutGlobalScopes()->findOrFail($this->curso->fresh()->temaIdPara(Sexo::Varon));
    $otro = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'grado_id' => 2, 'division' => 'B']);

    Volt::test('cursos.disenos', ['curso' => $otro])->set('partida.varon', 'curso:'.$this->curso->id)->call('usarPartida', 'varon');

    $copia = Tema::withoutGlobalScopes()->findOrFail($otro->fresh()->temaIdPara(Sexo::Varon));
    expect($copia->id)->not->toBe($tema->id)->and($copia->layout_extra)->toEqual($tema->layout_extra);
});
