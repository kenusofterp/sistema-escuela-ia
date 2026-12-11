<?php

use App\Enums\Sexo;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Imagen;
use App\Models\Tema;
use App\Models\User;
use App\Services\ValidadorLayout;
use Database\Seeders\TemasBaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(TemasBaseSeeder::class);

    $this->escuela = Escuela::factory()->create();
    $this->otraEscuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->colega = User::factory()->maestra()->for($this->escuela)->create();
    $this->directivo = User::factory()->directivo()->for($this->escuela)->create();
    $this->ajena = User::factory()->maestra()->for($this->otraEscuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id]);

    $this->imagen = fn (?Escuela $e, ?User $u = null) => Imagen::withoutGlobalScopes()->create([
        'escuela_id' => $e?->id, 'user_id' => $u?->id, 'nombre' => 'img', 'tipo' => 'dibujo',
        'path' => 'x.png', 'mime' => 'image/png', 'ancho_px' => 10, 'alto_px' => 10,
    ]);
    $this->layoutCon = fn (array $el) => ['hoja' => ['fondo' => ['color' => '#ffffff']], 'elementos' => [
        array_merge(['id' => 'e1', 'x' => 10, 'y' => 10, 'ancho' => 50, 'alto' => 20], $el),
    ]];
});

/** Abre el editor y devuelve el tema que quedó asignado al curso. */
function abrirEditor($test, string $sexo = 'varon'): Tema
{
    $test->actingAs($test->maestra)->get(route('editor.show', [$test->curso, $sexo, 'portada']))->assertOk();

    return Tema::withoutGlobalScopes()->findOrFail($test->curso->fresh()->temaIdPara(Sexo::from($sexo)));
}

test('al abrir el editor sobre un tema base, se clona como diseño propio de la maestra', function () {
    $base = Tema::withoutGlobalScopes()->whereNull('escuela_id')->where('para_sexo', 'varon')->first();

    $tema = abrirEditor($this);

    expect($tema->id)->not->toBe($base->id)
        ->and($tema->user_id)->toBe($this->maestra->id)
        ->and($tema->escuela_id)->toBe($this->escuela->id)
        ->and($tema->layout_portada)->toEqual($base->layout_portada);

    // La segunda vez reutiliza el mismo, no vuelve a clonar.
    expect(abrirEditor($this)->id)->toBe($tema->id);
});

test('el autoguardado va al borrador y no cambia la versión; guardar la sube y limpia el borrador', function () {
    $tema = abrirEditor($this);
    $layout = ($this->layoutCon)(['tipo' => 'texto', 'valor' => 'Hola']);

    $this->putJson(route('editor.borrador', $tema), ['variante' => 'portada', 'layout' => $layout])->assertOk();
    $tema->refresh();
    expect($tema->version)->toBe(1)
        ->and($tema->borrador['portada']['layout']['elementos'][0]['valor'])->toBe('Hola')
        ->and($tema->layout_portada['elementos'][0]['valor'] ?? null)->not->toBe('Hola');

    $this->postJson(route('editor.guardar', $tema), ['variante' => 'portada', 'layout' => $layout])
        ->assertOk()->assertJsonPath('version', 2);
    $tema->refresh();
    expect($tema->version)->toBe(2)
        ->and($tema->borrador)->toBeNull()
        ->and($tema->layout_portada['elementos'][0]['valor'])->toBe('Hola');
});

test('otra maestra (misma escuela u otra) no puede ver ni guardar el diseño', function () {
    $tema = abrirEditor($this);
    $layout = ($this->layoutCon)(['tipo' => 'texto', 'valor' => 'x']);

    foreach ([$this->colega, $this->ajena] as $u) {
        $this->actingAs($u);
        // 403 o 404 (el curso ajeno ni siquiera se resuelve): nunca 200.
        expect($this->get(route('editor.show', [$this->curso, 'varon', 'portada']))->status())->toBeIn([403, 404]);
        expect($this->putJson(route('editor.borrador', $tema), ['variante' => 'portada', 'layout' => $layout])->status())->toBeIn([403, 404]);
        expect($this->postJson(route('editor.guardar', $tema), ['variante' => 'portada', 'layout' => $layout])->status())->toBeIn([403, 404]);
        expect($this->postJson(route('editor.vista-previa', $this->curso), ['variante' => 'portada', 'sexo' => 'varon', 'layout' => $layout])->status())->toBeIn([403, 404]);
    }

    expect($this->directivo->can('update', $tema))->toBeTrue()
        ->and($this->colega->can('view', $tema))->toBeFalse()
        ->and($this->ajena->can('view', $tema))->toBeFalse();
});

test('los temas globales se ven pero solo el superadmin los edita', function () {
    $global = Tema::withoutGlobalScopes()->whereNull('escuela_id')->first();
    $super = User::factory()->superadmin()->create();

    expect($this->maestra->can('view', $global))->toBeTrue()
        ->and($this->maestra->can('update', $global))->toBeFalse()
        ->and($this->directivo->can('update', $global))->toBeFalse()
        ->and($super->can('update', $global))->toBeTrue();
});

test('policy de imágenes: propias, compartidas y globales sí; de otra maestra u otra escuela no', function () {
    $propia = ($this->imagen)($this->escuela, $this->maestra);
    $deColega = ($this->imagen)($this->escuela, $this->colega);
    $compartida = ($this->imagen)($this->escuela);
    $global = ($this->imagen)(null);
    $ajena = ($this->imagen)($this->otraEscuela);

    $m = $this->maestra;
    expect([$m->can('view', $propia), $m->can('view', $compartida), $m->can('view', $global)])->toBe([true, true, true])
        ->and([$m->can('view', $deColega), $m->can('view', $ajena)])->toBe([false, false])
        ->and([$m->can('delete', $propia), $m->can('delete', $compartida)])->toBe([true, false])
        ->and($this->directivo->can('delete', $compartida))->toBeTrue();

    $this->actingAs($m);
    expect(collect($this->getJson(route('biblioteca.json'))->assertOk()->json())->pluck('id')->all())
        ->toContain($propia->id, $compartida->id, $global->id)
        ->not->toContain($deColega->id, $ajena->id);
});

test('el validador rechaza imágenes de otra escuela y acepta las propias y globales', function () {
    $v = app(ValidadorLayout::class);
    $ajena = ($this->imagen)($this->otraEscuela);
    $propia = ($this->imagen)($this->escuela, $this->maestra);
    $global = ($this->imagen)(null);

    expect(fn () => $v->validar(($this->layoutCon)(['tipo' => 'imagen', 'imagen_id' => $ajena->id]), 'portada', $this->escuela->id))
        ->toThrow(ValidationException::class);
    expect(fn () => $v->validar(['hoja' => ['fondo' => ['imagen_id' => $ajena->id]], 'elementos' => []], 'portada', $this->escuela->id))
        ->toThrow(ValidationException::class);

    foreach ([$propia, $global] as $img) {
        $ok = $v->validar(($this->layoutCon)(['tipo' => 'imagen', 'imagen_id' => $img->id]), 'portada', $this->escuela->id);
        expect($ok['elementos'][0]['imagen_id'])->toBe($img->id);
    }

    // Y por HTTP: el borrador con una imagen ajena devuelve 422 y no se guarda.
    $tema = abrirEditor($this);
    $this->putJson(route('editor.borrador', $tema), ['variante' => 'portada', 'layout' => ($this->layoutCon)(['tipo' => 'imagen', 'imagen_id' => $ajena->id])])
        ->assertUnprocessable()->assertJsonValidationErrors('layout');
    expect($tema->fresh()->borrador)->toBeNull();
});

test('el validador descarta claves desconocidas, acota valores y respeta la variante', function () {
    $v = app(ValidadorLayout::class);

    $limpio = $v->validar(($this->layoutCon)([
        'tipo' => 'texto', 'valor' => '<script>alert(1)</script>', 'x' => -9999, 'onclick' => 'mal',
        'estilo' => ['fuente' => 'Comic Sans', 'color' => 'javascript:x', 'tamano' => 9000],
    ]), 'portada', $this->escuela->id);
    $el = $limpio['elementos'][0];

    expect($el)->not->toHaveKey('onclick')
        ->and($el['x'])->toBeGreaterThanOrEqual(-297)
        ->and($el['valor'])->toBe('alert(1)') // sin HTML: las etiquetas se descartan
        ->and($el['estilo']['fuente'] ?? config('portadas.fuente_por_defecto'))->toBeIn(array_keys(config('portadas.fuentes')))
        ->and($el['estilo']['color'] ?? '#000000')->toMatch('/^#[0-9a-f]{6}$/i')
        ->and($el['estilo']['tamano'] ?? 0)->toBeLessThan(9000);

    expect(fn () => $v->validar(($this->layoutCon)(['tipo' => 'grilla']), 'portada', $this->escuela->id))->toThrow(ValidationException::class);
    expect(fn () => $v->validar(($this->layoutCon)(['tipo' => 'foto_alumno']), 'grupal', $this->escuela->id))->toThrow(ValidationException::class);
    expect(fn () => $v->validar(($this->layoutCon)(['tipo' => 'html']), 'portada', $this->escuela->id))->toThrow(ValidationException::class);
});

test('elegir un punto de partida reemplaza el diseño del curso por una copia', function () {
    $this->actingAs($this->maestra);
    $flores = Tema::withoutGlobalScopes()->whereNull('escuela_id')->where('nombre', 'Flores y mariposas')->firstOrFail();

    Volt::test('cursos.disenos', ['curso' => $this->curso])
        ->set('partida.varon', 'tema:'.$flores->id)->call('usarPartida', 'varon')->assertHasNoErrors();
    $tema = Tema::withoutGlobalScopes()->find($this->curso->fresh()->tema_varones_id);
    expect($tema->id)->not->toBe($flores->id)
        ->and($tema->user_id)->toBe($this->maestra->id)
        ->and($tema->layout_portada)->toEqual($flores->layout_portada);

    Volt::test('cursos.disenos', ['curso' => $this->curso])
        ->set('partida.mujer', 'blanco')->call('usarPartida', 'mujer');
    expect(Tema::withoutGlobalScopes()->find($this->curso->fresh()->tema_mujeres_id)->layout_portada['elementos'])->toBe([]);

    // No se puede partir de un tema privado de otra maestra.
    $privado = Tema::factory()->create(['escuela_id' => $this->escuela->id, 'user_id' => $this->colega->id]);
    Volt::test('cursos.disenos', ['curso' => $this->curso])
        ->set('partida.varon', 'tema:'.$privado->id)->call('usarPartida', 'varon')->assertForbidden();
});

test('el directivo comparte un diseño con la escuela y las maestras lo ven', function () {
    $tema = abrirEditor($this);

    $this->actingAs($this->directivo);
    Volt::test('cursos.disenos', ['curso' => $this->curso])->call('compartir', 'varon')->assertHasNoErrors();

    $deEscuela = Tema::withoutGlobalScopes()->where('escuela_id', $this->escuela->id)->whereNull('user_id')->sole();
    expect($deEscuela->id)->not->toBe($tema->id)
        ->and($this->colega->can('view', $deEscuela))->toBeTrue()
        ->and($this->colega->can('update', $deEscuela))->toBeFalse();

    $this->actingAs($this->maestra);
    Volt::test('cursos.disenos', ['curso' => $this->curso])->call('compartir', 'varon')->assertForbidden();
});

test('subir a la biblioteca exige confirmar los derechos sobre la imagen', function () {
    $this->actingAs($this->maestra);
    $archivo = fn () => UploadedFile::fake()->image('dino.png', 400, 300);

    $this->post(route('biblioteca.subir'), ['archivo' => $archivo(), 'tipo' => 'dibujo'], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('derechos');
    expect(Imagen::where('user_id', $this->maestra->id)->count())->toBe(0);

    $r = $this->post(route('biblioteca.subir'), ['archivo' => $archivo(), 'tipo' => 'dibujo', 'derechos' => '1', 'compartida' => '1'], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('origen', 'mia'); // una maestra no puede compartir
    $img = Imagen::findOrFail($r->json('id'));
    expect($img->user_id)->toBe($this->maestra->id)
        ->and($img->escuela_id)->toBe($this->escuela->id)
        ->and($img->derechos_aceptados_at)->not->toBeNull();
    Storage::disk('local')->assertExists($img->path);
});

test('el difuminado de imágenes y del fondo pasa por lista blanca', function () {
    $v = app(ValidadorLayout::class);
    $img = ($this->imagen)($this->escuela, $this->maestra);

    $ok = $v->validar(($this->layoutCon)(['tipo' => 'imagen', 'imagen_id' => $img->id, 'difuminado' => ['lado' => 'izquierda', 'cantidad' => 500, 'x' => 1]]), 'portada', $this->escuela->id);
    expect($ok['elementos'][0]['difuminado'])->toBe(['lado' => 'izquierda', 'cantidad' => 90]);

    $malo = $v->validar(($this->layoutCon)(['tipo' => 'imagen', 'imagen_id' => $img->id, 'difuminado' => ['lado' => 'url(x)']]), 'portada', $this->escuela->id);
    expect($malo['elementos'][0])->not->toHaveKey('difuminado');

    $layout = ($this->layoutCon)(['tipo' => 'texto', 'valor' => 'hola']);
    $layout['hoja']['fondo'] = ['color' => '#ffffff', 'imagen_id' => $img->id, 'difuminado' => ['lado' => 'costados', 'cantidad' => 25]];
    expect($v->validar($layout, 'portada', $this->escuela->id)['hoja']['fondo']['difuminado'])->toBe(['lado' => 'costados', 'cantidad' => 25]);
});
