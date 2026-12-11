<?php

use App\Actions\InscribirAlumno;
use App\Enums\Sexo;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Generacion;
use App\Models\Inscripcion;
use App\Models\Tema;
use App\Models\User;
use App\Support\Archivos;
use Database\Seeders\TemasBaseSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TemasBaseSeeder::class);
    $this->escuela = Escuela::factory()->create();
    $this->directivo = User::factory()->directivo()->for($this->escuela)->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->maestra2 = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create([
        'user_id' => $this->maestra->id, 'anio_lectivo' => 2026, 'grado_id' => 1, 'division' => 'A', 'turno' => 'manana',
    ]);

    $this->inscribir = function (Curso $curso, string $apellido, string $sexo = 'varon', bool $foto = false) {
        $a = Alumno::factory()->for($this->escuela)->create(['apellido' => $apellido, 'nombre' => 'X', 'sexo' => $sexo]);
        (new InscribirAlumno)($curso, $a);
        if ($foto) {
            Storage::disk('local')->put($p = "{$this->escuela->id}/fotos/{$a->id}.jpg", 'jpg');
            $a->forceFill(['foto_path' => $p])->save();
        }

        return $a;
    };

    $this->generacion = function (Curso $curso) {
        Storage::disk('local')->put($p = "generaciones/{$curso->id}/x.pdf", '%PDF');

        return Generacion::create([
            'escuela_id' => $curso->escuela_id, 'curso_id' => $curso->id, 'user_id' => $curso->user_id ?? $this->directivo->id,
            'anio_lectivo' => $curso->anio_lectivo, 'tipo' => 'completo', 'estado' => 'listo', 'pdf_path' => $p, 'cantidad_hojas' => 3,
        ]);
    };
});

test('pasar de año conserva alumnos, orden y diseños (copiados), y el año anterior sigue descargable', function () {
    $a = ($this->inscribir)($this->curso, 'Alvarez');
    $b = ($this->inscribir)($this->curso, 'Benitez');
    $repite = ($this->inscribir)($this->curso, 'Castro');
    $m = ($this->inscribir)($this->curso, 'Mujer', 'mujer');
    $this->curso->inscripciones()->where('alumno_id', $b->id)->update(['orden' => 1]);
    $this->curso->inscripciones()->where('alumno_id', $a->id)->update(['orden' => 2]);

    // Diseño propio de varones, con una portada editada.
    $this->actingAs($this->maestra)->get(route('editor.show', [$this->curso, 'varon', 'portada']))->assertOk();
    $temaViejo = Tema::find($this->curso->fresh()->tema_varones_id);
    $temaViejo->update(['layout_portada' => ['hoja' => ['fondo' => ['color' => '#123456']], 'elementos' => []]]);
    $g = ($this->generacion)($this->curso);

    $this->actingAs($this->directivo);
    Volt::test('cursos.promover', ['curso' => $this->curso])
        ->assertSet('grado_id', 2)->assertSet('anio_lectivo', 2027)
        ->set('user_id', $this->maestra2->id)
        ->set('pasan', [(string) $a->id, (string) $b->id, (string) $m->id])
        ->call('promover')
        ->assertHasNoErrors();

    $nuevo = Curso::where('anio_lectivo', 2027)->sole();
    expect($nuevo->nombre())->toBe('2° A')
        ->and($nuevo->user_id)->toBe($this->maestra2->id)
        ->and($nuevo->inscriptosOrdenados(Sexo::Varon)->pluck('alumno_id')->all())->toBe([$b->id, $a->id])
        ->and($nuevo->inscriptosOrdenados(Sexo::Mujer)->pluck('alumno_id')->all())->toBe([$m->id])
        ->and(Inscripcion::where('alumno_id', $repite->id)->count())->toBe(1);

    $temaNuevo = Tema::find($nuevo->tema_varones_id);
    expect($temaNuevo->id)->not->toBe($temaViejo->id)
        ->and($temaNuevo->user_id)->toBe($this->maestra2->id)
        ->and($temaNuevo->layout_portada['hoja']['fondo']['color'])->toBe('#123456')
        // las mujeres usaban el tema base global: se comparte, no se copia
        ->and(Tema::find($nuevo->tema_mujeres_id)->escuela_id)->toBeNull();

    // El curso viejo no cambió y su PDF sigue disponible.
    expect($this->curso->fresh()->inscripciones()->count())->toBe(4)
        ->and($this->curso->fresh()->tema_varones_id)->toBe($temaViejo->id);
    $this->actingAs($this->maestra)->get(route('generaciones.descargar', $g))->assertOk();
    Volt::test('cursos.historial', ['curso' => $this->curso])->assertSee('Descargar');

    // La maestra nueva solo ve su curso: ni el historial ni el PDF del año anterior (no era suyo).
    $this->actingAs($this->maestra2);
    Volt::test('cursos.historial', ['curso' => $nuevo])->assertSee('Todavía no se generó')->assertDontSee('Descargar');
    // El directivo ve todo el recorrido del grupo.
    $this->actingAs($this->directivo);
    Volt::test('cursos.historial', ['curso' => $nuevo])->assertSee('2026 · 1° A')->assertSee('Descargar');
    $this->actingAs($this->maestra2);
    $this->get(route('generaciones.descargar', $g))->assertForbidden();
});

test('no se puede promover a un curso que ya existe ni con alumnos ya inscriptos ese año', function () {
    $a = ($this->inscribir)($this->curso, 'Alvarez');
    $otro2027 = Curso::factory()->for($this->escuela)->create(['anio_lectivo' => 2027, 'grado_id' => 2, 'division' => 'B', 'turno' => 'manana']);
    (new InscribirAlumno)($otro2027, $a);
    Curso::factory()->for($this->escuela)->create(['anio_lectivo' => 2027, 'grado_id' => 2, 'division' => 'A', 'turno' => 'manana']);

    $this->actingAs($this->directivo);
    Volt::test('cursos.promover', ['curso' => $this->curso])->call('promover')->assertHasErrors('division');
    Volt::test('cursos.promover', ['curso' => $this->curso])->set('division', 'C')->call('promover')->assertHasErrors('alumnos');
    expect(Curso::where('anio_lectivo', 2027)->count())->toBe(2);
});

test('solo el directivo puede pasar de año', function () {
    $this->actingAs($this->maestra);
    expect($this->get(route('cursos.promover', $this->curso))->status())->toBe(403);
});

test('archivar: solo la maestra, con el año cerrado, y deja el curso de solo lectura', function () {
    $this->actingAs($this->directivo);
    $this->curso->update(['cerrado_at' => now()]);
    Volt::test('cursos.cierre-anio', ['curso' => $this->curso->fresh()])->call('archivar')->assertForbidden();

    $this->actingAs($this->maestra);
    Volt::test('cursos.cierre-anio', ['curso' => $this->curso->fresh()])->call('archivar');
    expect($this->curso->fresh()->archivado())->toBeTrue();

    $this->get(route('cursos.show', $this->curso))->assertOk();
    $this->get(route('editor.show', [$this->curso, 'varon', 'portada']))->assertForbidden();
    Volt::test('cursos.generar', ['curso' => $this->curso])->call('generar', 'completo')->assertForbidden();
});

test('la purga respeta los 60 días y a los alumnos que siguen en la escuela', function () {
    $sigue = ($this->inscribir)($this->curso, 'Sigue', foto: true);
    $seFue = ($this->inscribir)($this->curso, 'SeFue', foto: true);
    $g = ($this->generacion)($this->curso);

    $nuevo = Curso::factory()->for($this->escuela)->create(['anio_lectivo' => 2027, 'grado_id' => 2, 'division' => 'A']);
    (new InscribirAlumno)($nuevo, $sigue);

    // Archivado hace 59 días: no se toca nada.
    $this->curso->update(['archivado_at' => now()->subDays(59)]);
    $this->artisan('portadas:purgar-archivados')->assertSuccessful();
    expect($seFue->fresh()->foto_path)->not->toBeNull()->and($g->fresh()->pdf_path)->not->toBeNull();

    // A los 61 días: se borran el PDF y la foto del que se fue; la del que sigue queda.
    $this->curso->update(['archivado_at' => now()->subDays(61)]);
    $fotoSeFue = $seFue->foto_path;
    $this->artisan('portadas:purgar-archivados --simular')->assertSuccessful();
    Storage::disk('local')->assertExists($fotoSeFue);

    $this->artisan('portadas:purgar-archivados')->assertSuccessful();
    expect($seFue->fresh()->foto_path)->toBeNull()
        ->and($sigue->fresh()->foto_path)->not->toBeNull()
        ->and($g->fresh()->pdf_path)->toBeNull()
        ->and($g->fresh()->exists)->toBeTrue();
    Storage::disk('local')->assertMissing($fotoSeFue);
    Storage::disk('local')->assertMissing("generaciones/{$this->curso->id}/x.pdf");

    // Si el curso nuevo también se archiva hace más de 60 días, ahí sí se borra.
    $nuevo->update(['archivado_at' => now()->subDays(70)]);
    $this->artisan('portadas:purgar-archivados');
    expect($sigue->fresh()->foto_path)->toBeNull();
});

test('ninguna ruta de archivo responde sin firma', function () {
    $a = ($this->inscribir)($this->curso, 'Alvarez', foto: true);
    $this->actingAs($this->maestra);

    $this->get("/archivos/foto/{$a->id}")->assertForbidden();
    $this->get("/archivos/foto/{$a->id}?signature=falsa&expires=".(time() + 600))->assertForbidden();
    $this->get(Archivos::foto($a))->assertOk();
});

test('la purga también borra la foto original y el encuadre', function () {
    $seFue = ($this->inscribir)($this->curso, 'SeFue', foto: true);
    Storage::disk('local')->put($orig = "{$this->escuela->id}/fotos/{$seFue->id}_original.jpg", 'jpg');
    $seFue->forceFill(['foto_original_path' => $orig, 'foto_recorte' => ['x' => 0, 'y' => 0, 'width' => 4, 'height' => 5]])->save();

    $this->curso->update(['archivado_at' => now()->subDays(61)]);
    $this->artisan('portadas:purgar-archivados')->assertSuccessful();

    Storage::disk('local')->assertMissing($orig);
    expect($seFue->fresh()->foto_original_path)->toBeNull()->and($seFue->fresh()->foto_recorte)->toBeNull();
});
