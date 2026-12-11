<?php

use App\Actions\PromoverCurso;
use App\Enums\Sexo;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\Imagen;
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
    $this->duenia = User::factory()->maestra()->for($this->escuela)->create();
    $this->colega = User::factory()->maestra()->for($this->escuela)->create();
    $this->directivo = User::factory()->directivo()->for($this->escuela)->create();

    Storage::disk('local')->put('imagenes/original.png', 'contenido');
    $this->imagen = Imagen::create([
        'escuela_id' => $this->escuela->id, 'user_id' => $this->duenia->id, 'nombre' => 'dino', 'tipo' => 'dibujo',
        'path' => 'imagenes/original.png', 'mime' => 'image/png', 'ancho_px' => 10, 'alto_px' => 10,
    ]);

    // Cada variante con un color distinto y la imagen privada en el fondo y en un elemento.
    $layout = fn (string $color) => [
        'hoja' => ['fondo' => ['color' => $color, 'imagen_id' => $this->imagen->id]],
        'elementos' => [['id' => 'i', 'tipo' => 'imagen', 'imagen_id' => $this->imagen->id, 'x' => 0, 'y' => 0, 'ancho' => 50, 'alto' => 50]],
    ];
    $tema = fn (string $sexo, string $n) => Tema::factory()->create([
        'escuela_id' => $this->escuela->id, 'user_id' => $this->duenia->id, 'para_sexo' => $sexo, 'nombre' => "Dinos · B4 {$sexo}",
        'layout_portada' => $layout("#{$n}00001"), 'layout_grupal' => $layout("#{$n}00002"), 'layout_extra' => $layout("#{$n}00003"),
    ]);
    $this->origen = Curso::factory()->for($this->escuela)->create([
        'user_id' => $this->duenia->id, 'anio_lectivo' => 2026, 'grado_id' => 1, 'division' => 'A',
        'tema_varones_id' => $tema('varon', 'a')->id, 'tema_mujeres_id' => $tema('mujer', 'b')->id,
    ]);
    $this->destino = Curso::factory()->for($this->escuela)->create([
        'user_id' => $this->colega->id, 'anio_lectivo' => 2026, 'grado_id' => 1, 'division' => 'B',
    ]);

    $this->copiar = fn () => Volt::test('cursos.disenos', ['curso' => $this->destino->fresh()])
        ->set('cursoOrigen', (string) $this->origen->id)->call('copiarCurso');
    $this->temaDe = fn (Curso $c, Sexo $s) => Tema::withoutGlobalScopes()->findOrFail($c->fresh()->temaIdPara($s));
});

test('sin habilitar, el curso de otra maestra no aparece ni se puede copiar', function () {
    $this->actingAs($this->colega);

    expect(Curso::disenosCopiablesPara($this->colega)->pluck('id')->all())->toBe([$this->destino->id]);
    ($this->copiar)()->assertForbidden();
    Volt::test('cursos.disenos', ['curso' => $this->destino])
        ->set('partida.varon', 'curso:'.$this->origen->id)->call('usarPartida', 'varon')->assertForbidden();
    expect($this->destino->fresh()->tema_varones_id)->toBeNull();
});

test('habilitado, copia varones y mujeres con sus tres hojas y sin tocar el original', function () {
    $this->actingAs($this->duenia);
    Volt::test('cursos.disenos', ['curso' => $this->origen])->set('permiteCopiar', true)->assertHasNoErrors();
    expect($this->origen->fresh()->permite_copiar_disenos)->toBeTrue();

    $this->actingAs($this->colega);
    Volt::test('cursos.disenos', ['curso' => $this->destino])->assertSee($this->duenia->name);
    ($this->copiar)()->assertHasNoErrors()->assertSee('se copiaron los diseños');

    foreach (Sexo::cases() as $sexo) {
        $original = ($this->temaDe)($this->origen, $sexo);
        $copia = ($this->temaDe)($this->destino, $sexo);
        expect($copia->id)->not->toBe($original->id)
            ->and($copia->user_id)->toBe($this->colega->id)
            ->and($copia->nombre)->toBe("Dinos · {$this->destino->nombre()} {$sexo->plural()}");
        foreach (Tema::VARIANTES as $v) {
            expect($copia->layout($v)['hoja']['fondo']['color'])->toBe($original->layout($v)['hoja']['fondo']['color']);
        }
    }

    $copia = ($this->temaDe)($this->destino, Sexo::Varon);
    $this->postJson(route('editor.guardar', $copia), ['variante' => 'portada', 'layout' => ['hoja' => ['fondo' => ['color' => '#ffffff']], 'elementos' => []]])->assertOk();
    expect(($this->temaDe)($this->origen, Sexo::Varon)->layout_portada['hoja']['fondo']['color'])->toBe('#a00001');
});

test('las imágenes privadas se copian una sola vez y no dependen de las originales', function () {
    $this->origen->update(['permite_copiar_disenos' => true]);
    $this->actingAs($this->colega);
    ($this->copiar)()->assertHasNoErrors();
    ($this->copiar)()->assertHasNoErrors();

    $copia = Imagen::where('user_id', $this->colega->id)->sole();
    foreach (Sexo::cases() as $sexo) {
        foreach (Tema::VARIANTES as $v) {
            $l = ($this->temaDe)($this->destino, $sexo)->layout($v);
            expect($l['hoja']['fondo']['imagen_id'])->toBe($copia->id)->and($l['elementos'][0]['imagen_id'])->toBe($copia->id);
        }
    }

    $this->actingAs($this->duenia);
    Volt::test('biblioteca')->call('borrar', $this->imagen->id);
    Storage::disk('local')->assertMissing('imagenes/original.png');

    $this->actingAs($this->colega)->get(Archivos::imagen($copia->fresh()))->assertOk();
});

test('habilitar la copia no da acceso al curso', function () {
    $this->origen->update(['permite_copiar_disenos' => true]);
    $this->actingAs($this->colega);

    foreach ([
        route('cursos.show', $this->origen),
        route('cursos.disenos', $this->origen),
        route('editor.show', [$this->origen, 'varon', 'portada']),
        route('cursos.vista-previa', [$this->origen, 'hoja' => 'diseno', 'sexo' => 'varon', 'variante' => 'portada']),
    ] as $url) {
        $this->get($url)->assertForbidden();
    }
    Volt::test('cursos.disenos', ['curso' => $this->origen])->assertForbidden();
});

test('no se copia de otra escuela aunque esté habilitado', function () {
    $this->origen->update(['permite_copiar_disenos' => true]);
    $ajena = User::factory()->maestra()->for(Escuela::factory())->create();

    expect($ajena->can('copiarDisenos', $this->origen))->toBeFalse();
    $this->actingAs($ajena);
    expect(Curso::disenosCopiablesPara($ajena)->count())->toBe(0);
});

test('el directivo no puede habilitarlo (el curso es de la maestra), ni nadie en un curso archivado', function () {
    $this->actingAs($this->directivo);
    Volt::test('cursos.disenos', ['curso' => $this->origen])->set('permiteCopiar', true)->assertForbidden();
    expect($this->origen->fresh()->permite_copiar_disenos)->toBeFalse();

    $this->origen->update(['archivado_at' => now()]);
    $this->actingAs($this->duenia);
    Volt::test('cursos.disenos', ['curso' => $this->origen->fresh()])->set('permiteCopiar', true)->assertForbidden();
});

test('compartir con la escuela deja las imágenes compartidas', function () {
    $this->actingAs($this->directivo);
    Volt::test('cursos.disenos', ['curso' => $this->origen])->call('compartir', 'varon')->assertHasNoErrors();

    $tema = Tema::where('escuela_id', $this->escuela->id)->whereNull('user_id')->sole();
    $imagen = Imagen::findOrFail($tema->layout_portada['hoja']['fondo']['imagen_id']);
    expect($imagen->user_id)->toBeNull()->and($this->colega->can('view', $imagen))->toBeTrue();
});

test('el cambio de año lleva las imágenes, aunque la maestra nueva esté parada en otra escuela', function () {
    $this->colega->forceFill(['escuela_id' => Escuela::factory()->create()->id])->save();
    $this->actingAs($this->directivo);

    $nuevo = app(PromoverCurso::class)($this->origen, [
        'anio_lectivo' => 2027, 'grado_id' => 2, 'division' => 'A', 'turno' => $this->origen->turno->value, 'user_id' => $this->colega->id,
    ], $this->directivo);

    $tema = ($this->temaDe)($nuevo, Sexo::Varon);
    $imagen = Imagen::withoutGlobalScopes()->findOrFail($tema->layout_portada['hoja']['fondo']['imagen_id']);
    expect($tema->escuela_id)->toBe($this->escuela->id)
        ->and($imagen->escuela_id)->toBe($this->escuela->id)
        ->and($imagen->user_id)->toBe($this->colega->id);
});
