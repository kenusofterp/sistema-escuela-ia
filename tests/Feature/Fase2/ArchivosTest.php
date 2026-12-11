<?php

use App\Actions\InscribirAlumno;
use App\Models\AccesoArchivo;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use App\Support\Archivos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('local');
    $this->escuela = Escuela::factory()->create();
    $this->maestra = User::factory()->maestra()->for($this->escuela)->create();
    $this->curso = Curso::factory()->for($this->escuela)->create(['user_id' => $this->maestra->id]);
    $this->alumno = Alumno::factory()->for($this->escuela)->create(['foto_path' => 'alumnos/x.jpg']);
    Storage::disk('local')->put('alumnos/x.jpg', 'jpg');
    (new InscribirAlumno)($this->curso, $this->alumno);
});

test('ninguna foto es accesible sin firma', function () {
    $this->actingAs($this->maestra)->get("/archivos/foto/{$this->alumno->id}")->assertForbidden();
});

test('la maestra del curso ve la foto con URL firmada y queda registrado', function () {
    $this->actingAs($this->maestra)->get(Archivos::foto($this->alumno))->assertOk();

    expect(AccesoArchivo::sole()->user_id)->toBe($this->maestra->id);
});

test('otra maestra no ve la foto aunque tenga la URL firmada', function () {
    $url = Archivos::foto($this->alumno);

    $this->actingAs(User::factory()->maestra()->for($this->escuela)->create())->get($url)->assertForbidden();
});

test('alguien de otra escuela no ve la foto', function () {
    $url = Archivos::foto($this->alumno);

    $this->actingAs(User::factory()->directivo()->create())->get($url)->assertNotFound();
});

test('la URL firmada vence a los 10 minutos', function () {
    $url = Archivos::foto($this->alumno);
    $this->travel(11)->minutes();

    $this->actingAs($this->maestra)->get($url)->assertForbidden();
});

test('el directivo sube el logo y los SVG se sanitizan', function () {
    $directivo = User::factory()->directivo()->for($this->escuela)->create();
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><circle r="5" onclick="x()"/></svg>';

    $this->actingAs($directivo);
    Volt::test('escuela.datos')
        ->set('logo', UploadedFile::fake()->createWithContent('logo.svg', $svg))
        ->assertHasNoErrors();

    $guardado = Storage::disk('local')->get($this->escuela->refresh()->logo_path);
    expect($guardado)->toContain('<circle')->not->toContain('script')->not->toContain('onclick');
});
