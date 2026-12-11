<?php

use App\Actions\InvitarUsuario;
use App\Enums\Rol;
use App\Mail\InvitacionMail;
use App\Models\Escuela;
use App\Models\Invitacion;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

test('el directivo invita a una maestra y ella crea su cuenta con nombre visible', function () {
    Mail::fake();
    $escuela = Escuela::factory()->create();
    $directivo = User::factory()->directivo()->for($escuela)->create();

    $this->actingAs($directivo);
    Volt::test('escuela.maestras')->set('email', 'Nueva@Escuela.test')->call('invitar')->assertHasNoErrors();

    $token = null;
    Mail::assertSent(InvitacionMail::class, function (InvitacionMail $mail) use (&$token) {
        $token = $mail->token;

        return $mail->hasTo('nueva@escuela.test');
    });

    auth()->logout();

    Volt::test('invitacion.aceptar', ['token' => $token])
        ->set('name', 'Mariana López')
        ->set('nombre_visible', 'Seño Mariana')
        ->set('password', 'secreto-largo-123')
        ->set('password_confirmation', 'secreto-largo-123')
        ->call('aceptar')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $user = User::withoutGlobalScopes()->where('email', 'nueva@escuela.test')->first();
    expect($user)->not->toBeNull()
        ->and($user->escuela_id)->toBe($escuela->id)
        ->and($user->rol)->toBe(Rol::Maestra)
        ->and($user->nombre_visible)->toBe('Seño Mariana')
        ->and($user->escuelas()->pluck('escuelas.id')->all())->toBe([$escuela->id])
        ->and(Invitacion::first()->accepted_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

test('una invitación usada o vencida no sirve', function () {
    Mail::fake();
    $escuela = Escuela::factory()->create();
    (new InvitarUsuario)($escuela, 'x@escuela.test', Rol::Maestra);
    $token = null;
    Mail::assertSent(InvitacionMail::class, function ($m) use (&$token) {
        $token = $m->token;

        return true;
    });

    Invitacion::query()->update(['expires_at' => now()->subDay()]);

    Volt::test('invitacion.aceptar', ['token' => $token])
        ->assertSee('Invitación no válida')
        ->set('name', 'X')->set('nombre_visible', 'Seño X')
        ->set('password', 'secreto-largo-123')->set('password_confirmation', 'secreto-largo-123')
        ->call('aceptar')
        ->assertStatus(410);
});

test('no se puede invitar a alguien que ya está en la escuela', function () {
    Mail::fake();
    $escuela = Escuela::factory()->create();
    $existente = User::factory()->for($escuela)->create();

    expect(fn () => (new InvitarUsuario)($escuela, $existente->email, Rol::Maestra))
        ->toThrow(ValidationException::class);
});

test('el registro público está deshabilitado', function () {
    $this->get('/register')->assertNotFound();
});
