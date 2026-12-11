<?php

use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->admin = User::factory()->superadmin()->create();
    $this->escuela = Escuela::factory()->create(['nombre' => 'Escuela Uno']);
    $this->otra = Escuela::factory()->create(['nombre' => 'Escuela Dos']);
});

test('el admin crea una escuela y va directo a administrarla', function () {
    $this->actingAs($this->admin);
    Volt::test('admin.escuelas')->set('nombre', 'Escuela Nueva')->call('crear')
        ->assertRedirect(route('admin.escuela', Escuela::where('nombre', 'Escuela Nueva')->first()));
});

test('el admin crea la cuenta de una maestra en una escuela y ya puede entrar', function () {
    $this->actingAs($this->admin);
    $html = Volt::test('admin.escuela', ['escuela' => $this->escuela])
        ->set('cuenta', ['name' => 'Mariana López', 'nombre_visible' => 'Seño Mariana', 'email' => 'Mariana@Mail.test', 'rol' => 'maestra', 'password' => ''])
        ->call('crearCuenta')
        ->assertHasNoErrors()
        ->assertSee('se muestran una sola vez')
        ->html();

    $m = User::where('email', 'mariana@mail.test')->firstOrFail();
    expect(preg_match('/Contraseña: (\w+)/u', $html, $coincide))->toBe(1);
    $clave = $coincide[1];
    expect($m->escuela_id)->toBe($this->escuela->id)
        ->and($m->esMaestra())->toBeTrue()
        ->and(Hash::check($clave, $m->password))->toBeTrue()
        ->and($m->escuelas()->whereKey($this->escuela->id)->wherePivot('rol', 'maestra')->exists())->toBeTrue();

    // Con contraseña elegida; y el email repetido se rechaza.
    Volt::test('admin.escuela', ['escuela' => $this->escuela])
        ->set('cuenta', ['name' => 'Otra', 'nombre_visible' => '', 'email' => 'mariana@mail.test', 'rol' => 'maestra', 'password' => ''])
        ->call('crearCuenta')->assertHasErrors('cuenta.email');

    auth()->logout();
    expect(auth()->attempt(['email' => 'mariana@mail.test', 'password' => $clave]))->toBeTrue();
    $this->get(route('cursos.index'))->assertOk();
});

test('el admin crea cursos y asigna la maestra; solo maestras activas de esa escuela', function () {
    $m = User::factory()->maestra()->for($this->escuela)->create();
    $ajena = User::factory()->maestra()->for($this->otra)->create();
    $this->actingAs($this->admin);

    $c = Volt::test('admin.escuela', ['escuela' => $this->escuela])
        ->set('pestana', 'cursos')
        ->set('grado_id', 3)->set('division', 'b')->set('turno', 'tarde')->set('user_id', $m->id)
        ->call('guardarCurso')->assertHasNoErrors();

    $curso = Curso::where('escuela_id', $this->escuela->id)->firstOrFail();
    expect($curso->division)->toBe('B')->and($curso->user_id)->toBe($m->id)->and($curso->anio_lectivo)->toBe(now()->year);

    // Duplicado y maestra de otra escuela: rechazados.
    $c->call('nuevoCurso')->set('grado_id', 3)->set('division', 'B')->set('turno', 'tarde')->call('guardarCurso')->assertHasErrors('division');
    $c->call('asignar', $curso->id, $ajena->id)->assertHasErrors('user_id');
    expect($curso->fresh()->user_id)->toBe($m->id);

    $c->call('asignar', $curso->id, '')->assertHasNoErrors();
    expect($curso->fresh()->user_id)->toBeNull();

    // Jardín (grado 0)
    $c->call('nuevoCurso')->set('grado_id', 0)->set('division', 'a')->set('turno', 'manana')->call('guardarCurso')->assertHasNoErrors();
    expect(Curso::where('escuela_id', $this->escuela->id)->where('grado_id', 0)->sole()->nombre())->toBe('Jardín A');
});

test('desde la ficha: sumar a otra escuela, asignar cursos de las dos, cambiar rol y quitar', function () {
    $m = User::factory()->maestra()->for($this->escuela)->create();
    $c1 = Curso::factory()->for($this->escuela)->create(['user_id' => null, 'anio_lectivo' => now()->year]);
    $c2 = Curso::factory()->for($this->otra)->create(['user_id' => null, 'anio_lectivo' => now()->year]);
    $this->actingAs($this->admin);

    $f = Volt::test('admin.usuario', ['usuario' => $m]);
    // Todavía no está en la escuela Dos: ese curso no se le puede asignar.
    $f->set('cursoNuevo', (string) $c2->id)->call('asignarCurso');
    expect($c2->fresh()->user_id)->toBeNull();

    $f->set('escuelaNueva', (string) $this->otra->id)->set('rolNuevo', 'maestra')->call('sumarEscuela')->assertHasNoErrors();
    expect($m->escuelas()->count())->toBe(2)->and($m->fresh()->escuela_id)->toBe($this->escuela->id);

    $f->set('cursoNuevo', (string) $c1->id)->call('asignarCurso')->assertHasNoErrors();
    $f->set('cursoNuevo', (string) $c2->id)->call('asignarCurso')->assertHasNoErrors();
    expect($c1->fresh()->user_id)->toBe($m->id)->and($c2->fresh()->user_id)->toBe($m->id);

    $f->call('soltarCurso', $c1->id);
    expect($c1->fresh()->user_id)->toBeNull();

    $f->call('cambiarRol', $this->escuela->id, 'directivo');
    expect($m->fresh()->rol->value)->toBe('directivo');

    // Quitarla de la escuela en la que está parada: pasa a la otra; sus cursos de la quitada quedan libres.
    $c1->update(['user_id' => $m->id]);
    $f->call('quitarEscuela', $this->escuela->id);
    $m->refresh();
    expect($m->escuela_id)->toBe($this->otra->id)->and($m->esMaestra())->toBeTrue()
        ->and($c1->fresh()->user_id)->toBeNull()->and($c2->fresh()->user_id)->toBe($m->id);
});

test('nueva contraseña y desactivar la cuenta', function () {
    $m = User::factory()->maestra()->for($this->escuela)->create();
    $this->actingAs($this->admin);
    Volt::test('admin.usuario', ['usuario' => $m])->call('nuevaClave');
    expect(Hash::check(session('clave')['clave'], $m->fresh()->password))->toBeTrue();

    Volt::test('admin.usuario', ['usuario' => $m])->call('alternarCuenta');
    expect($m->fresh()->activo)->toBeFalse();
});

test('la lista de personas crea la cuenta en la escuela elegida', function () {
    $this->actingAs($this->admin);
    Volt::test('admin.usuarios')
        ->set('cuenta', ['name' => 'Laura', 'nombre_visible' => '', 'email' => 'laura@mail.test', 'rol' => 'directivo', 'password' => 'unaClave123', 'escuela_id' => (string) $this->otra->id])
        ->call('crear')->assertHasNoErrors();
    $l = User::where('email', 'laura@mail.test')->firstOrFail();
    expect($l->escuela_id)->toBe($this->otra->id)->and($l->esDirectivo())->toBeTrue()->and(Hash::check('unaClave123', $l->password))->toBeTrue();

    Volt::test('admin.usuarios')->set('buscar', 'laur')->assertSee('laura@mail.test');
});

test('solo el superadmin entra al panel de administración', function () {
    $dir = User::factory()->directivo()->for($this->escuela)->create();
    $m = User::factory()->maestra()->for($this->escuela)->create();
    foreach ([$dir, $m] as $u) {
        $this->actingAs($u)->get(route('admin.escuela', $this->escuela))->assertForbidden();
        $this->actingAs($u)->get(route('admin.usuarios'))->assertForbidden();
        $this->actingAs($u)->get(route('admin.usuario', $m))->assertForbidden();
    }
    $this->actingAs($this->admin)->get(route('admin.escuela', $this->escuela))->assertOk();
    $this->actingAs($this->admin)->get(route('admin.usuarios'))->assertOk();
    $this->actingAs($this->admin)->get(route('admin.usuario', $m))->assertOk();
    $this->actingAs($this->admin)->get(route('admin.usuario', $this->admin))->assertNotFound();
});
