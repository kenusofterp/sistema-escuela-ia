<?php

use App\Actions\InvitarUsuario;
use App\Enums\Rol;
use App\Mail\InvitacionMail;
use App\Mail\SumadaAEscuelaMail;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Volt\Volt;

beforeEach(function () {
    Mail::fake();
    $this->a = Escuela::factory()->create(['nombre' => 'Escuela A']);
    $this->b = Escuela::factory()->create(['nombre' => 'Escuela B']);
    $this->dirA = User::factory()->directivo()->for($this->a)->create();
    $this->dirB = User::factory()->directivo()->for($this->b)->create();
    $this->maestra = User::factory()->maestra()->for($this->a)->create(['email' => 'mariana@gmail.com']);
    $this->cursoA = Curso::factory()->for($this->a)->create(['user_id' => $this->maestra->id]);
});

test('invitar a alguien que ya tiene cuenta la suma a la escuela sin crear otra cuenta', function () {
    $this->actingAs($this->dirB);
    Volt::test('escuela.maestras')->set('email', 'Mariana@gmail.com')->call('invitar')->assertHasNoErrors();

    Mail::assertSent(SumadaAEscuelaMail::class, fn ($m) => $m->hasTo('mariana@gmail.com'));
    Mail::assertNotSent(InvitacionMail::class);
    expect(User::where('email', 'mariana@gmail.com')->count())->toBe(1)
        ->and($this->maestra->escuelas()->pluck('escuelas.id')->sort()->values()->all())->toBe([$this->a->id, $this->b->id])
        // sigue trabajando en la escuela A hasta que elija la B
        ->and($this->maestra->fresh()->escuela_id)->toBe($this->a->id);

    // Y aparece en el equipo de B, y se le pueden asignar cursos de B.
    Volt::test('escuela.maestras')->assertSee('mariana@gmail.com');
    Volt::test('escuela.cursos')->set('grado_id', 3)->set('division', 'C')->set('user_id', $this->maestra->id)->call('guardar')->assertHasNoErrors();
    expect(Curso::withoutGlobalScopes()->where('escuela_id', $this->b->id)->where('user_id', $this->maestra->id)->exists())->toBeTrue();
});

test('la maestra cambia de escuela y solo ve los cursos de la escuela elegida', function () {
    $this->maestra->sumarAEscuela($this->b, Rol::Maestra);
    $cursoB = Curso::factory()->for($this->b)->create(['user_id' => $this->maestra->id]);

    $this->actingAs($this->maestra);
    $this->get(route('cursos.show', $this->cursoA))->assertOk();
    expect($this->get(route('cursos.show', $cursoB))->status())->toBeIn([403, 404]);

    Volt::test('selector-escuela')->set('escuela', $this->b->id)->assertRedirect(route('dashboard'));
    expect($this->maestra->fresh()->escuela_id)->toBe($this->b->id);

    $this->actingAs($this->maestra->fresh());
    $this->get(route('cursos.show', $cursoB))->assertOk();
    expect($this->get(route('cursos.show', $this->cursoA))->status())->toBeIn([403, 404]);
});

test('no se puede elegir una escuela a la que no pertenece', function () {
    $this->actingAs($this->maestra);
    Volt::test('selector-escuela')->set('escuela', $this->b->id)->assertForbidden();
    expect($this->maestra->fresh()->escuela_id)->toBe($this->a->id);
});

test('puede ser directivo en una escuela y maestra en otra', function () {
    (new InvitarUsuario)($this->b, 'mariana@gmail.com', Rol::Directivo);
    $this->maestra->refresh()->cambiarEscuela($this->b->id);

    expect($this->maestra->fresh()->esDirectivo())->toBeTrue();
    $this->maestra->refresh()->cambiarEscuela($this->a->id);
    expect($this->maestra->fresh()->esMaestra())->toBeTrue();
});

test('dar de baja en una escuela no afecta la otra; sin ninguna, no puede entrar', function () {
    $this->maestra->sumarAEscuela($this->b, Rol::Maestra);

    $this->actingAs($this->dirA);
    Volt::test('escuela.maestras')->call('alternarActivo', $this->maestra->id);

    // Estaba parada en A: al entrar la pasa a B.
    $this->actingAs($this->maestra->fresh());
    $this->get(route('cursos.index'))->assertOk();
    expect($this->maestra->fresh()->escuela_id)->toBe($this->b->id);

    // Si también la dan de baja en B, se cierra la sesión.
    $this->maestra->escuelas()->updateExistingPivot($this->b->id, ['activo' => false]);
    $this->actingAs($this->maestra->fresh());
    $this->get(route('cursos.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('un directivo no puede dar de baja a alguien de otra escuela', function () {
    $this->actingAs($this->dirB);
    Volt::test('escuela.maestras')->call('alternarActivo', $this->maestra->id)->assertForbidden();
});

test('el directivo puede invitar a otro directivo', function () {
    $this->actingAs($this->dirA);
    Volt::test('escuela.maestras')->set('email', 'vice@escuela.test')->set('rol', 'directivo')->call('invitar')->assertHasNoErrors();
    Mail::assertSent(InvitacionMail::class, fn ($m) => $m->invitacion->rol === Rol::Directivo);
});
