<?php

use App\Actions\InscribirAlumno;
use App\Contracts\PdfRenderer;
use App\Jobs\GenerarPortadasCurso;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Generacion;
use App\Models\Inscripcion;
use App\Models\Tema;
use App\Models\User;
use App\Services\LayoutsBase;
use App\Services\Placeholders;
use App\Services\ResolutorTema;
use Database\Seeders\TemasBaseSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\Fakes\PdfRendererFalso;

beforeEach(function () {
    Storage::fake('local');
    $this->pdf = new PdfRendererFalso;
    $this->app->instance(PdfRenderer::class, $this->pdf);

    $this->seed(TemasBaseSeeder::class);

    $this->escuela = Escuela::factory()->create(['nombre' => 'Escuela Bernardo de Irigoyen']);
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create(['nombre_visible' => 'Seño Mariana']);
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id, 'grado_id' => 1, 'division' => 'A', 'anio_lectivo' => 2027]);

    $this->inscribir = function (string $apellido, string $sexo) {
        $a = Alumno::factory()->for($this->escuela)->create(['apellido' => $apellido, 'nombre' => 'X', 'sexo' => $sexo]);
        (new InscribirAlumno)($this->curso, $a);

        return $a;
    };
});

test('el PDF completo sale en orden: portadas varones, portadas mujeres, grupal varones, grupal mujeres', function () {
    ($this->inscribir)('Mujer B', 'mujer');
    ($this->inscribir)('Varon B', 'varon');
    ($this->inscribir)('Mujer A', 'mujer');
    ($this->inscribir)('Varon A', 'varon');

    $this->actingAs($this->maestra);
    Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'completo')->assertHasNoErrors();

    $g = Generacion::sole();
    expect($g->estado)->toBe('listo')
        ->and($g->cantidad_hojas)->toBe(6)
        ->and($g->user_id)->toBe($this->maestra->id)
        ->and($g->anio_lectivo)->toBe(2027);
    Storage::disk('local')->assertExists($g->pdf_path);

    $paginas = $this->pdf->paginas();
    expect(array_map(fn ($p) => $p['campos']['{apellido}'] ?: 'grupal', $paginas))
        ->toBe(['Varon A', 'Varon B', 'Mujer A', 'Mujer B', 'grupal', 'grupal'])
        ->and(array_column($paginas[4]['alumnos'], 'nombre'))->toHaveCount(2);
});

test('los datos de la escuela y la maestra salen del sistema, no se tipean', function () {
    $a = ($this->inscribir)('Frias', 'mujer');
    $campos = Placeholders::para($this->curso, $a);

    expect($campos['{escuela}'])->toBe('Escuela Bernardo de Irigoyen')
        ->and($campos['{seño}'])->toBe('Seño Mariana')
        ->and($campos['{curso}'])->toBe('1° A')
        ->and($campos['{anio}'])->toBe('2027')
        ->and($campos['{apellido_nombre}'])->toBe('Frias, X');
});

test('cada portada usa el diseño de su sexo salvo que se le asigne otro', function () {
    $temaV = Tema::factory()->create(['escuela_id' => $this->escuela->id, 'nombre' => 'V', 'layout_portada' => ['hoja' => [], 'elementos' => [['id' => 'x', 'tipo' => 'texto', 'valor' => 'DISEÑO-V']]]]);
    $temaM = Tema::factory()->create(['escuela_id' => $this->escuela->id, 'nombre' => 'M', 'layout_portada' => ['hoja' => [], 'elementos' => [['id' => 'x', 'tipo' => 'texto', 'valor' => 'DISEÑO-M']]]]);
    $temaEspecial = Tema::factory()->create(['escuela_id' => $this->escuela->id, 'nombre' => 'E', 'layout_portada' => ['hoja' => [], 'elementos' => [['id' => 'x', 'tipo' => 'texto', 'valor' => 'DISEÑO-ESPECIAL']]]]);
    $this->curso->update(['tema_varones_id' => $temaV->id, 'tema_mujeres_id' => $temaM->id]);

    ($this->inscribir)('A', 'varon');
    $b = ($this->inscribir)('B', 'varon');
    ($this->inscribir)('C', 'mujer');
    Inscripcion::where('alumno_id', $b->id)->update(['tema_id' => $temaEspecial->id]);

    $this->actingAs($this->maestra);
    Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'portadas_curso');

    expect(array_map(fn ($p) => $p['layout']['elementos'][0]['valor'], $this->pdf->paginas()))
        ->toBe(['DISEÑO-V', 'DISEÑO-ESPECIAL', 'DISEÑO-M']);
});

test('un tema de otra escuela nunca se usa', function () {
    $ajeno = Tema::factory()->create(['escuela_id' => Escuela::factory()->create()->id, 'layout_portada' => ['hoja' => [], 'elementos' => [['id' => 'x', 'tipo' => 'texto', 'valor' => 'AJENO']]]]);
    $this->curso->update(['tema_varones_id' => $ajeno->id]);
    ($this->inscribir)('A', 'varon');

    $this->actingAs($this->maestra);
    Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'portadas_curso');

    expect($this->pdf->paginas()[0]['layout']['elementos'][0]['valor'] ?? null)->not->toBe('AJENO');
});

test('portada de un solo alumno', function () {
    ($this->inscribir)('A', 'varon');
    $b = ($this->inscribir)('B', 'mujer');

    $this->actingAs($this->maestra);
    Volt::test('cursos.generar', ['curso' => $this->curso])
        ->set('hoja', 'portada:'.$b->id)
        ->call('generar', 'portada_alumno');

    expect($this->pdf->paginas())->toHaveCount(1)
        ->and($this->pdf->paginas()[0]['campos']['{apellido}'])->toBe('B');
});

test('si un sexo pasa el máximo de la grilla se avisa y no se genera la grupal', function () {
    foreach (range(1, 37) as $i) {
        ($this->inscribir)("V{$i}", 'varon');
    }
    Queue::fake();

    $this->actingAs($this->maestra);
    Volt::test('cursos.generar', ['curso' => $this->curso])
        ->assertSee('Hoja grupal demasiado grande')
        ->call('generar', 'grupales')
        ->assertHasErrors('generar');

    Queue::assertNothingPushed();
    expect(Generacion::count())->toBe(0);
});

test('la generación va a la cola', function () {
    ($this->inscribir)('A', 'varon');
    Queue::fake();

    $this->actingAs($this->maestra);
    Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'completo');

    Queue::assertPushed(GenerarPortadasCurso::class);
    expect(Generacion::sole()->estado)->toBe('pendiente');
});

test('un error en la generación queda registrado', function () {
    ($this->inscribir)('A', 'varon');
    $this->app->instance(PdfRenderer::class, new class implements PdfRenderer
    {
        public function render(string $html, bool $documento = false): string
        {
            throw new RuntimeException('Chromium no arrancó');
        }
    });

    $this->actingAs($this->maestra);
    try {
        Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'completo');
    } catch (RuntimeException) {
        // en la cola sync la excepción sube; el job ya marcó el error
    }

    expect(Generacion::sole())->estado->toBe('error')->error->toContain('Chromium');
});

test('ZIP con un PDF por alumno', function () {
    ($this->inscribir)('Gómez', 'varon');
    ($this->inscribir)('Pérez', 'mujer');

    $this->actingAs($this->maestra);
    Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'zip');

    $g = Generacion::sole();
    $zip = new ZipArchive;
    $tmp = tempnam(sys_get_temp_dir(), 'z');
    file_put_contents($tmp, Storage::disk('local')->get($g->pdf_path));
    $zip->open($tmp);
    $nombres = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();

    expect($nombres)->toBe(['gomez_x.pdf', 'perez_x.pdf']);
});

test('se descarga solo desde el curso propio', function () {
    ($this->inscribir)('A', 'varon');
    $this->actingAs($this->maestra);
    Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'completo');
    $g = Generacion::sole();

    $this->get(route('generaciones.descargar', $g))->assertOk()->assertDownload();

    $this->actingAs(User::factory()->maestra()->for($this->escuela)->create())
        ->get(route('generaciones.descargar', $g))->assertForbidden();
});

test('la vista previa usa el mismo documento que el PDF y respeta permisos', function () {
    $a = ($this->inscribir)('Frias', 'mujer');
    $this->actingAs($this->maestra);

    $this->get(route('cursos.vista-previa', [$this->curso, 'hoja' => 'portada', 'alumno' => $a->id]))
        ->assertOk()->assertSee('Portadas.renderDocumento', false)->assertSee('Frias');

    $this->actingAs(User::factory()->maestra()->for($this->escuela)->create())
        ->get(route('cursos.vista-previa', [$this->curso, 'hoja' => 'portada', 'alumno' => $a->id]))
        ->assertForbidden();
});

test('el layout básico de emergencia existe si no hay temas base', function () {
    Tema::query()->withoutGlobalScopes()->delete();
    $a = ($this->inscribir)('A', 'varon');

    $tema = app(ResolutorTema::class)->paraInscripcion(Inscripcion::sole(), $this->curso);
    expect($tema->layout_portada)->toEqual(LayoutsBase::basicoPortada());
});

test('se puede borrar una generación del historial, con su archivo', function () {
    ($this->inscribir)('Varon A', 'varon');
    $this->actingAs($this->maestra);
    Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'completo');
    $g = Generacion::sole();
    Storage::disk('local')->assertExists($g->pdf_path);

    Volt::test('cursos.historial', ['curso' => $this->curso])->call('borrar', $g->id)->assertHasNoErrors();

    expect(Generacion::count())->toBe(0);
    Storage::disk('local')->assertMissing($g->pdf_path);
});

test('no se puede borrar una generación de un curso que no se ve', function () {
    $g = Generacion::create(['escuela_id' => $this->escuela->id, 'curso_id' => $this->curso->id, 'user_id' => $this->maestra->id,
        'anio_lectivo' => 2027, 'tipo' => 'zip', 'estado' => 'pendiente']);
    $otra = User::factory()->maestra()->for($this->escuela)->create();
    $suCurso = Curso::factory()->for($this->escuela)->create(['user_id' => $otra->id, 'anio_lectivo' => 2027, 'grado_id' => 2]);

    $this->actingAs($otra);
    Volt::test('cursos.historial', ['curso' => $suCurso])->call('borrar', $g->id)->assertNotFound();
    expect(Generacion::count())->toBe(1);
});

test('si la generación se borró mientras esperaba en la cola, el trabajo no hace nada', function () {
    $g = Generacion::create(['escuela_id' => $this->escuela->id, 'curso_id' => $this->curso->id, 'user_id' => $this->maestra->id,
        'anio_lectivo' => 2027, 'tipo' => 'zip', 'estado' => 'pendiente']);
    $g->delete();

    app()->call([new GenerarPortadasCurso($g->id), 'handle']);
    expect(Generacion::count())->toBe(0);
});

test('"Generar ahora" procesa una generación en cola sin el worker, y el trabajo encolado ya no la repite', function () {
    Queue::fake();
    ($this->inscribir)('Varon A', 'varon');
    $this->actingAs($this->maestra);
    $pagina = Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'portadas_curso')->assertSee('Generar ahora');
    $g = Generacion::sole();
    expect($g->estado)->toBe('pendiente');

    $pagina->call('generarAhora', $g->id)->assertSee('Descargar');
    $g->refresh();
    expect($g->estado)->toBe('listo');
    Storage::disk('local')->assertExists($g->pdf_path);
    $renders = count($this->pdf->htmls);

    app()->call([new GenerarPortadasCurso($g->id), 'handle']);
    expect(count($this->pdf->htmls))->toBe($renders)->and($g->fresh()->pdf_path)->toBe($g->pdf_path);
});
