<?php

use App\Actions\ImportarFotosZip;
use App\Actions\InscribirAlumno;
use App\Enums\Sexo;
use App\Exceptions\GrillaExcedida;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use App\Services\GrillaLayout;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('local');
    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->otra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id]);

    $this->inscribir = function (string $apellido, string $nombre, string $sexo = 'varon') {
        $a = Alumno::factory()->for($this->escuela)->create(compact('apellido', 'nombre', 'sexo'));
        (new InscribirAlumno)($this->curso, $a);

        return $a;
    };

    /** JPEG de ancho × alto con GD. */
    $this->jpeg = function (int $ancho, int $alto): string {
        $im = imagecreatetruecolor($ancho, $alto);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 120, 40));
        ob_start();
        imagejpeg($im);

        return ob_get_clean();
    };
});

test('grilla: cada tramo de cantidad de alumnos y el tope de 36', function (int $n, int $filas, int $columnas) {
    expect(GrillaLayout::para($n))->toBe(['filas' => $filas, 'columnas' => $columnas]);
})->with([
    [1, 2, 4], [8, 2, 4], [9, 3, 5], [15, 3, 5], [16, 4, 6], [24, 4, 6], [25, 5, 6], [30, 5, 6], [31, 6, 6], [36, 6, 6],
]);

test('grilla: con 37 alumnos avisa que no entran', function () {
    GrillaLayout::para(37);
})->throws(GrillaExcedida::class);

test('subir una foto exige la autorización y la deja en 600×750 sin metadatos', function () {
    $alumno = ($this->inscribir)('Pérez', 'Juan');
    $this->actingAs($this->maestra);
    $foto = UploadedFile::fake()->createWithContent('foto.jpg', ($this->jpeg)(900, 900));

    Volt::test('cursos.foto-alumno', ['curso' => $this->curso])
        ->call('abrir', $alumno->id)
        ->set('foto', $foto)
        ->call('guardar')
        ->assertHasErrors(['autorizado' => 'accepted']);
    expect($alumno->fresh()->foto_path)->toBeNull();

    Volt::test('cursos.foto-alumno', ['curso' => $this->curso])
        ->call('abrir', $alumno->id)
        ->set('foto', UploadedFile::fake()->createWithContent('foto.jpg', ($this->jpeg)(900, 900)))
        ->set('autorizado', true)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertDispatched('alumnos-actualizados');

    $alumno->refresh();
    expect($alumno->autorizacion_foto_user_id)->toBe($this->maestra->id)
        ->and($alumno->autorizacion_foto_at)->not->toBeNull()
        ->and($alumno->foto_path)->toStartWith("{$this->escuela->id}/fotos/");
    Storage::disk('local')->assertExists($alumno->foto_path);
    [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($alumno->foto_path));
    expect([$w, $h])->toBe([600, 750]);

    // Reemplazar borra la anterior.
    $anterior = $alumno->foto_path;
    Volt::test('cursos.foto-alumno', ['curso' => $this->curso])
        ->call('abrir', $alumno->id)
        ->set('foto', UploadedFile::fake()->createWithContent('otra.jpg', ($this->jpeg)(400, 500)))
        ->set('autorizado', true)
        ->call('guardar');
    Storage::disk('local')->assertMissing($anterior);
});

test('otra maestra no puede cargar fotos en un curso ajeno', function () {
    $alumno = ($this->inscribir)('Pérez', 'Juan');
    $this->actingAs($this->otra);

    Volt::test('cursos.foto-alumno', ['curso' => $this->curso])->call('abrir', $alumno->id)->assertForbidden();
});

test('ZIP de fotos: empareja sin tildes ni orden, lista las que no coinciden y se asignan a mano', function () {
    $juan = ($this->inscribir)('Pérez García', 'Juan Martín');
    $sofia = ($this->inscribir)('Gómez', 'Sofía', 'mujer');
    $ana = ($this->inscribir)('López', 'Ana', 'mujer');

    $zipPath = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $zip->addFromString('fotos/PEREZ_GARCIA_juan_martin.JPG', ($this->jpeg)(800, 1000));
    $zip->addFromString('sofia gomez.jpeg', ($this->jpeg)(800, 1000));
    $zip->addFromString('anita.jpg', ($this->jpeg)(800, 1000));
    $zip->addFromString('__MACOSX/._anita.jpg', 'basura');
    $zip->addFromString('leeme.txt', 'hola');
    $zip->addFromString('rota.jpg', 'no es imagen');
    $zip->close();

    $this->actingAs($this->maestra);
    $c = Volt::test('cursos.importar', ['curso' => $this->curso])
        ->set('zip', UploadedFile::fake()->createWithContent('fotos.zip', file_get_contents($zipPath)))
        ->call('importarZip')
        ->assertHasErrors('autorizadoLote')
        ->set('autorizadoLote', true)
        ->call('importarZip')
        ->assertHasNoErrors();

    $r = $c->get('resultadoZip');
    expect(collect($r['asignadas'])->pluck('alumno_id')->sort()->values()->all())->toBe(collect([$juan->id, $sofia->id])->sort()->values()->all())
        ->and(collect($r['sin_match'])->pluck('archivo')->sort()->values()->all())->toBe(['anita.jpg', 'rota.jpg'])
        ->and($juan->fresh()->foto_path)->not->toBeNull()
        ->and($ana->fresh()->foto_path)->toBeNull();

    $indice = collect($r['sin_match'])->search(fn ($i) => $i['archivo'] === 'anita.jpg');
    $temporal = $r['sin_match'][$indice]['path'];
    $c->set("asignar.{$indice}", $ana->id)->call('asignarFoto', $indice)->assertHasNoErrors();
    expect($ana->fresh()->foto_path)->not->toBeNull()
        ->and($ana->fresh()->autorizacion_foto_user_id)->toBe($this->maestra->id);
    Storage::disk('local')->assertMissing($temporal);

    // Al terminar se descartan los temporales que quedaron.
    $resto = collect($c->get('resultadoZip')['sin_match'])->pluck('path');
    $c->call('terminarZip');
    $resto->each(fn ($p) => Storage::disk('local')->assertMissing($p));
});

test('normalizar nombres de archivo', function () {
    expect(ImportarFotosZip::normalizar('Pérez García, Juan'))->toBe(ImportarFotosZip::normalizar('juan_perez_garcia'))
        ->and(ImportarFotosZip::normalizar('Ñandú  Ñoño'))->toBe('nandu_nono');
});

test('reordenar a mano guarda el orden; "orden alfabético" lo deshace', function () {
    $a = ($this->inscribir)('Alvarez', 'A');
    $b = ($this->inscribir)('Benitez', 'B');
    $c = ($this->inscribir)('Castro', 'C');
    $m = ($this->inscribir)('Mujer', 'M', 'mujer');
    $this->actingAs($this->maestra);

    $comp = Volt::test('cursos.show', ['curso' => $this->curso])->call('ordenar', 'varon', [$c->id, $a->id, $b->id]);
    expect($this->curso->inscriptosOrdenados(Sexo::Varon)->pluck('alumno_id')->all())->toBe([$c->id, $a->id, $b->id]);

    // Un nuevo alumno va al final del orden manual.
    $d = ($this->inscribir)('Aaron', 'D');
    expect($this->curso->inscriptosOrdenados(Sexo::Varon)->pluck('alumno_id')->last())->toBe($d->id);

    // No se aceptan listas incompletas ni alumnos de otro sexo.
    $comp->call('ordenar', 'varon', [$a->id, $b->id])->assertStatus(422);
    Volt::test('cursos.show', ['curso' => $this->curso])->call('ordenar', 'varon', [$a->id, $b->id, $c->id, $m->id])->assertStatus(422);

    Volt::test('cursos.show', ['curso' => $this->curso])->call('ordenAlfabetico', 'varon');
    expect($this->curso->inscriptosOrdenados(Sexo::Varon)->pluck('alumno_id')->all())->toBe([$d->id, $a->id, $b->id, $c->id]);
});

test('otra maestra no puede reordenar', function () {
    $a = ($this->inscribir)('Alvarez', 'A');
    $this->actingAs($this->otra);
    Volt::test('cursos.show', ['curso' => $this->curso])->assertForbidden();
});

test('foto nueva: guarda la original y el encuadre; después se reencuadra sin volver a autorizar', function () {
    $alumno = ($this->inscribir)('Pérez', 'Juan');
    $this->actingAs($this->maestra);
    $recorte = ['x' => 100, 'y' => 50, 'width' => 400, 'height' => 500, 'rotate' => 0, 'scaleX' => 1, 'scaleY' => 1, 'malo' => '<x>'];

    Volt::test('cursos.foto-alumno', ['curso' => $this->curso])
        ->call('abrir', $alumno->id)
        ->set('foto', UploadedFile::fake()->createWithContent('foto.jpg', ($this->jpeg)(600, 750)))
        ->set('original', UploadedFile::fake()->createWithContent('original.jpg', ($this->jpeg)(1200, 900)))
        ->set('autorizado', true)
        ->call('guardar', $recorte)
        ->assertHasNoErrors();

    $alumno->refresh();
    $autorizadaEl = $alumno->autorizacion_foto_at;
    expect($alumno->foto_original_path)->toEndWith('_original.jpg')
        ->and($alumno->foto_recorte)->toBe(['x' => 100, 'y' => 50, 'width' => 400, 'height' => 500, 'rotate' => 0, 'scaleX' => 1, 'scaleY' => 1]);
    [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($alumno->foto_original_path));
    expect([$w, $h])->toBe([1200, 900]);

    // Reencuadrar: sin original nueva y sin marcar la autorización otra vez.
    $this->travel(5)->minutes();
    [$fotoVieja, $original] = [$alumno->foto_path, $alumno->foto_original_path];
    Volt::test('cursos.foto-alumno', ['curso' => $this->curso])
        ->call('abrir', $alumno->id)
        ->set('foto', UploadedFile::fake()->createWithContent('foto.jpg', ($this->jpeg)(600, 750)))
        ->call('guardar', ['x' => -50, 'y' => 0, 'width' => 800, 'height' => 1000, 'rotate' => 90, 'scaleX' => -1, 'scaleY' => 1])
        ->assertHasNoErrors();

    $alumno->refresh();
    expect($alumno->foto_original_path)->toBe($original)
        ->and($alumno->foto_path)->not->toBe($fotoVieja)
        ->and($alumno->foto_recorte['x'])->toEqual(-50)
        ->and($alumno->foto_recorte['scaleX'])->toBe(-1)
        ->and($alumno->autorizacion_foto_at->equalTo($autorizadaEl))->toBeTrue();
    Storage::disk('local')->assertMissing($fotoVieja);
    Storage::disk('local')->assertExists($original);

    // La original se sirve solo con URL firmada; quitar la foto borra las dos.
    $this->get(\App\Support\Archivos::fotoOriginal($alumno))->assertOk();
    $this->get("/archivos/foto_original/{$alumno->id}")->assertForbidden();
    Volt::test('cursos.foto-alumno', ['curso' => $this->curso])->call('abrir', $alumno->id)->call('quitarFoto');
    Storage::disk('local')->assertMissing($original);
    expect($alumno->fresh()->foto_original_path)->toBeNull()->and($alumno->fresh()->foto_recorte)->toBeNull();
});

test('sin original guardada, una foto sin original exige autorización', function () {
    $alumno = ($this->inscribir)('Pérez', 'Juan');
    $this->actingAs($this->maestra);

    Volt::test('cursos.foto-alumno', ['curso' => $this->curso])
        ->call('abrir', $alumno->id)
        ->set('foto', UploadedFile::fake()->createWithContent('foto.jpg', ($this->jpeg)(600, 750)))
        ->call('guardar', ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10])
        ->assertHasErrors(['autorizado' => 'accepted']);
});

test('las fotos del ZIP guardan la original y un encuadre centrado 4:5 para ajustar', function () {
    $juan = ($this->inscribir)('Pérez', 'Juan');
    $zipPath = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $zip->addFromString('perez juan.jpg', ($this->jpeg)(2000, 1250));
    $zip->close();

    app(ImportarFotosZip::class)($this->curso, $zipPath, $this->maestra);

    $juan->refresh();
    [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($juan->foto_original_path));
    expect([$w, $h])->toBe([1600, 1000])
        ->and($juan->foto_recorte)->toMatchArray(['x' => 400, 'y' => 0, 'width' => 800, 'height' => 1000]);
    [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($juan->foto_path));
    expect([$w, $h])->toBe([600, 750]);
});
