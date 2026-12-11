<?php

use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->escuelaA = Escuela::factory()->create();
    $this->escuelaB = Escuela::factory()->create();

    $this->maestraA1 = User::factory()->maestra()->for($this->escuelaA)->create();
    $this->maestraA2 = User::factory()->maestra()->for($this->escuelaA)->create();
    $this->directivoA = User::factory()->directivo()->for($this->escuelaA)->create();
    $this->maestraB = User::factory()->maestra()->for($this->escuelaB)->create();

    $this->cursoA1 = Curso::factory()->for($this->escuelaA)->create(['user_id' => $this->maestraA1->id]);
    $this->cursoA2 = Curso::factory()->for($this->escuelaA)->create(['user_id' => $this->maestraA2->id]);
    $this->cursoB = Curso::factory()->for($this->escuelaB)->create(['user_id' => $this->maestraB->id]);
});

test('el EscuelaScope oculta los datos de otra escuela', function () {
    $this->actingAs($this->maestraA1);

    expect(Curso::pluck('id')->all())->toEqualCanonicalizing([$this->cursoA1->id, $this->cursoA2->id])
        ->and($this->maestraA1->can('update', $this->maestraB))->toBeFalse()
        ->and(Curso::find($this->cursoB->id))->toBeNull();
});

test('el superadmin ve todas las escuelas', function () {
    $this->actingAs(User::factory()->superadmin()->create());

    expect(Curso::count())->toBe(3);
});

test('la maestra solo lista sus propios cursos', function () {
    $this->actingAs($this->maestraA1);

    Volt::test('cursos.index')
        ->assertSee($this->cursoA1->nombre())
        ->assertViewHas('cursos', fn ($cursos) => $cursos->pluck('id')->all() === [$this->cursoA1->id]);
});

test('la maestra no puede abrir el curso de otra maestra de su escuela', function () {
    $this->actingAs($this->maestraA1)
        ->get(route('cursos.show', $this->cursoA2))
        ->assertForbidden();
});

test('la maestra no puede abrir un curso de otra escuela (404 por el scope)', function () {
    $this->actingAs($this->maestraA1)
        ->get(route('cursos.show', $this->cursoB))
        ->assertNotFound();
});

test('el directivo ve todos los cursos de su escuela pero no los de otra', function () {
    $this->actingAs($this->directivoA);

    $this->get(route('cursos.show', $this->cursoA2))->assertOk();
    $this->get(route('cursos.show', $this->cursoB))->assertNotFound();
});

test('la maestra no accede a las pantallas del directivo ni del superadmin', function (string $ruta) {
    $this->actingAs($this->maestraA1)->get(route($ruta))->assertForbidden();
})->with(['escuela.datos', 'escuela.maestras', 'escuela.cursos', 'admin.escuelas']);

test('el directivo no accede al panel del superadmin', function () {
    $this->actingAs($this->directivoA)->get(route('admin.escuelas'))->assertForbidden();
});

test('el directivo accede a sus pantallas', function (string $ruta) {
    $this->actingAs($this->directivoA)->get(route($ruta))->assertOk();
})->with(['escuela.datos', 'escuela.maestras', 'escuela.cursos', 'cursos.index']);

test('el directivo solo lista maestras de su escuela', function () {
    $this->actingAs($this->directivoA);

    Volt::test('escuela.maestras')
        ->assertSee($this->maestraA1->name)
        ->assertDontSee($this->maestraB->name);
});

test('el directivo no puede asignar una maestra de otra escuela a un curso', function () {
    $this->actingAs($this->directivoA);

    Volt::test('escuela.cursos')
        ->set('grado_id', 4)->set('division', 'Z')->set('turno', 'tarde')
        ->set('user_id', $this->maestraB->id)
        ->call('guardar')
        ->assertHasErrors('user_id');
});

test('un usuario desactivado es expulsado', function () {
    $this->maestraA1->update(['activo' => false]);

    $this->actingAs($this->maestraA1)->get(route('cursos.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('cada rol aterriza en su pantalla', function () {
    $this->actingAs(User::factory()->superadmin()->create())->get('/dashboard')->assertRedirect(route('admin.escuelas'));
    $this->actingAs($this->maestraA1)->get('/dashboard')->assertRedirect(route('cursos.index'));
});
