<?php

use App\Actions\InvitarUsuario;
use App\Enums\Rol;
use App\Models\Escuela;
use Livewire\Volt\Component;

new class extends Component {
    public string $nombre = '';
    public string $nombre_corto = '';
    public string $localidad = '';

    /** @var array<int, string> email de directivo a invitar, por escuela */
    public array $emailDirectivo = [];

    /** @var array<int, string> rol con el que se invita, por escuela */
    public array $rolInvitado = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Escuela::class);
    }

    public function crear(): void
    {
        $this->authorize('create', Escuela::class);

        $datos = $this->validate([
            'nombre' => ['required', 'string', 'max:160'],
            'nombre_corto' => ['nullable', 'string', 'max:60'],
            'localidad' => ['nullable', 'string', 'max:120'],
        ]);

        $escuela = Escuela::create($datos);
        session()->flash('ok', 'Escuela creada. Ahora cargá sus maestras y sus cursos.');
        $this->redirectRoute('admin.escuela', $escuela, navigate: true);
    }

    public function alternarActiva(Escuela $escuela): void
    {
        $this->authorize('update', $escuela);
        $escuela->update(['activa' => ! $escuela->activa]);
    }

    public function invitarDirectivo(Escuela $escuela, InvitarUsuario $invitar): void
    {
        $this->authorize('update', $escuela);
        $this->validate(["emailDirectivo.{$escuela->id}" => ['required', 'email']], [], ["emailDirectivo.{$escuela->id}" => 'email']);

        $rol = Rol::tryFrom($this->rolInvitado[$escuela->id] ?? 'directivo');
        abort_unless(in_array($rol, [Rol::Directivo, Rol::Maestra], true), 422);
        $inv = $invitar($escuela, $this->emailDirectivo[$escuela->id], $rol, auth()->user());

        $this->emailDirectivo[$escuela->id] = '';
        session()->flash('ok', $inv ? 'Invitación enviada a '.$inv->email.'.' : 'Esa persona ya tenía cuenta: quedó sumada a '.$escuela->nombre.' como '.mb_strtolower($rol->etiqueta()).'.');
        session()->flash('link', $inv?->link);
    }

    public function with(): array
    {
        return [
            'escuelas' => Escuela::withCount(['miembros as users_count', 'cursos'])->with(['miembros' => fn ($q) => $q->orderBy('name')])->orderBy('nombre')->get(),
        ];
    }
}; ?>

<div class="space-y-8">
    <flux:heading size="xl">Escuelas</flux:heading>

    @if (session('ok'))
        <flux:callout variant="success" icon="check-circle" :heading="session('ok')" />
    @endif
    @if (session('link'))
        <x-link-invitacion :link="session('link')" />
    @endif

    <form wire:submit="crear" class="grid gap-4 md:grid-cols-4 items-end">
        <flux:input wire:model="nombre" label="Nombre completo" placeholder="Escuela Bernardo de Irigoyen" required />
        <flux:input wire:model="nombre_corto" label="Nombre corto" placeholder="Esc. B. de Irigoyen" />
        <flux:input wire:model="localidad" label="Localidad" />
        <flux:button type="submit" variant="primary">Agregar escuela</flux:button>
    </form>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Escuela</flux:table.column>
            <flux:table.column>Usuarios</flux:table.column>
            <flux:table.column>Cursos</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column>Invitar</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($escuelas as $escuela)
                <flux:table.row :key="$escuela->id">
                    <flux:table.cell>
                        <a href="{{ route('admin.escuela', $escuela) }}" wire:navigate class="font-medium hover:underline">{{ $escuela->nombre }}</a>
                        <div class="text-xs text-zinc-500">{{ $escuela->localidad }}</div>
                        @foreach ($escuela->miembros as $m)
                            <div @class(['text-xs', 'text-zinc-400 line-through' => ! $m->pivot->activo])>
                                {{ $m->name }} · {{ $m->pivot->rol === 'directivo' ? 'Directivo' : 'Maestra' }}
                            </div>
                        @endforeach
                    </flux:table.cell>
                    <flux:table.cell>{{ $escuela->users_count }}</flux:table.cell>
                    <flux:table.cell>{{ $escuela->cursos_count }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:button size="sm" variant="ghost" wire:click="alternarActiva({{ $escuela->id }})">
                            <flux:badge :color="$escuela->activa ? 'green' : 'zinc'" size="sm">{{ $escuela->activa ? 'Activa' : 'Inactiva' }}</flux:badge>
                        </flux:button>
                    </flux:table.cell>
                    <flux:table.cell>
                        <form wire:submit="invitarDirectivo({{ $escuela->id }})" class="flex gap-2">
                            <flux:input size="sm" type="email" wire:model="emailDirectivo.{{ $escuela->id }}" placeholder="email" />
                            <select wire:model="rolInvitado.{{ $escuela->id }}" class="rounded border-zinc-300 bg-transparent py-1 text-sm dark:border-zinc-600">
                                <option value="directivo">Directivo</option>
                                <option value="maestra">Maestra</option>
                            </select>
                            <flux:button size="sm" type="submit">Invitar</flux:button>
                        </form>
                        <flux:error name="emailDirectivo.{{ $escuela->id }}" />
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:button size="sm" variant="primary" icon="cog-6-tooth" :href="route('admin.escuela', $escuela)" wire:navigate>Administrar</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</div>
