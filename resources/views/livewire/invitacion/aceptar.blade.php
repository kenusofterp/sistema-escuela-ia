<?php

use App\Models\Invitacion;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    public string $token = '';
    public ?Invitacion $invitacion = null;

    public string $name = '';
    public string $nombre_visible = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->invitacion = Invitacion::with('escuela')
            ->where('token', hash('sha256', $token))
            ->first();
    }

    public function aceptar(): void
    {
        abort_unless($this->invitacion?->vigente(), 410);

        // Si mientras tanto ya se creó la cuenta (por otra escuela), solo se la suma a esta.
        if ($existente = User::where('email', $this->invitacion->email)->first()) {
            $existente->sumarAEscuela($this->invitacion->escuela, $this->invitacion->rol);
            $this->invitacion->update(['accepted_at' => now()]);
            session()->flash('status', 'Ya tenías cuenta: te sumamos a '.$this->invitacion->escuela->nombre.'. Entrá con tu email y contraseña.');
            $this->redirect(route('login'), navigate: true);

            return;
        }

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'nombre_visible' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = DB::transaction(function () {
            $user = User::create([
                'escuela_id' => $this->invitacion->escuela_id,
                'name' => $this->name,
                'nombre_visible' => $this->nombre_visible,
                'email' => $this->invitacion->email,
                'password' => $this->password,
                'rol' => $this->invitacion->rol,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->sumarAEscuela($this->invitacion->escuela, $this->invitacion->rol);
            $this->invitacion->update(['accepted_at' => now()]);

            return $user;
        });

        Auth::login($user);
        session()->regenerate();

        $this->redirect(route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div class="flex flex-col gap-6">
    @if (! $invitacion?->vigente())
        <x-auth-header title="Invitación no válida" description="El link venció o ya fue usado. Pedile a la dirección que te envíe una nueva invitación." />
    @else
        <x-auth-header :title="'Sumate a '.$invitacion->escuela->nombre"
                       :description="'Creá tu cuenta de '.$invitacion->rol->etiqueta().' ('.$invitacion->email.')'" />

        <form wire:submit="aceptar" class="flex flex-col gap-6">
            <flux:input wire:model="name" label="Nombre y apellido" required autofocus autocomplete="name" />

            <flux:input wire:model="nombre_visible" label="Nombre para las portadas"
                        description="Así aparece impreso en cada portada." placeholder="Seño Mariana" required />

            <flux:input wire:model="password" label="Contraseña" type="password" required autocomplete="new-password" />
            <flux:input wire:model="password_confirmation" label="Repetir contraseña" type="password" required autocomplete="new-password" />

            <flux:button type="submit" variant="primary" class="w-full">Crear cuenta</flux:button>
        </form>
    @endif
</div>
