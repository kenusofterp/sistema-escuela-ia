<?php

use App\Actions\InvitarUsuario;
use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component {
    public string $email = '';

    public string $rol = 'maestra';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function invitar(InvitarUsuario $invitar): void
    {
        $this->authorize('create', User::class);
        $this->validate([
            'email' => ['required', 'email'],
            'rol' => ['required', Rule::in([Rol::Maestra->value, Rol::Directivo->value])],
        ]);

        $inv = $invitar(auth()->user()->escuela, $this->email, Rol::from($this->rol), auth()->user());

        session()->flash('ok', $inv
            ? "Invitación enviada a {$this->email}. Tiene 7 días para crear su cuenta."
            : "{$this->email} ya tenía cuenta en otra escuela: quedó sumada a esta. Le avisamos por mail.");
        session()->flash('link', $inv?->link);
        $this->reset('email', 'rol');
    }

    /** Baja o alta en ESTA escuela (si trabaja en otras, ahí sigue igual). */
    public function alternarActivo(User $persona): void
    {
        $this->authorize('update', $persona);
        $escuelaId = auth()->user()->escuela_id;
        $actual = $persona->escuelas()->whereKey($escuelaId)->firstOrFail()->pivot->activo;
        $persona->escuelas()->updateExistingPivot($escuelaId, ['activo' => ! $actual]);
    }

    public function reenviar(Invitacion $invitacion, InvitarUsuario $invitar): void
    {
        $this->authorize('create', User::class);
        abort_unless($invitacion->escuela_id === auth()->user()->escuela_id, 404);
        $nueva = $invitar(auth()->user()->escuela, $invitacion->email, $invitacion->rol, auth()->user());
        session()->flash('ok', "Invitación reenviada a {$invitacion->email}.");
        session()->flash('link', $nueva?->link);
    }

    public function with(): array
    {
        $escuela = auth()->user()->escuela;

        return [
            'equipo' => $escuela->miembros()
                ->withCount(['cursos' => fn ($q) => $q->where('escuela_id', $escuela->id)])
                ->withCount('escuelas')
                ->orderByRaw("case escuela_user.rol when 'directivo' then 0 else 1 end")->orderBy('name')->get(),
            'pendientes' => Invitacion::where('escuela_id', $escuela->id)
                ->whereNull('accepted_at')->latest()->get(),
        ];
    }
}; ?>

<div class="space-y-8">
    <div>
        <flux:heading size="xl">Maestras y directivos</flux:heading>
        <flux:text class="mt-1">
            Invitá por email. Si la persona ya usa el sistema en otra escuela, se suma a esta con la misma cuenta
            y elige en qué escuela trabajar desde el menú.
        </flux:text>
    </div>

    @if (session('ok'))
        <flux:callout variant="success" icon="check-circle" :heading="session('ok')" />
    @endif
    @if (session('link'))
        <x-link-invitacion :link="session('link')" />
    @endif

    <form wire:submit="invitar" class="flex max-w-2xl flex-wrap items-end gap-3">
        <flux:input wire:model="email" type="email" label="Email" placeholder="maestra@gmail.com" class="min-w-64 flex-1" required />
        <flux:select wire:model="rol" label="Como" class="w-40">
            <flux:select.option value="maestra">Maestra</flux:select.option>
            <flux:select.option value="directivo">Directivo</flux:select.option>
        </flux:select>
        <flux:button type="submit" variant="primary" icon="envelope">Invitar</flux:button>
    </form>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Nombre</flux:table.column>
            <flux:table.column>Se imprime como</flux:table.column>
            <flux:table.column>Email</flux:table.column>
            <flux:table.column>Rol</flux:table.column>
            <flux:table.column>Cursos</flux:table.column>
            <flux:table.column>Estado en esta escuela</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($equipo as $p)
                <flux:table.row :key="$p->id">
                    <flux:table.cell>
                        {{ $p->name }}
                        @if ($p->escuelas_count > 1)
                            <flux:badge size="sm" color="blue" class="ml-1">también en {{ $p->escuelas_count - 1 }} escuela{{ $p->escuelas_count > 2 ? 's' : '' }} más</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $p->nombre_visible }}</flux:table.cell>
                    <flux:table.cell>{{ $p->email }}</flux:table.cell>
                    <flux:table.cell>{{ $p->pivot->rol === 'directivo' ? 'Directivo' : 'Maestra' }}</flux:table.cell>
                    <flux:table.cell>{{ $p->cursos_count }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($p->id === auth()->id())
                            <flux:badge color="green" size="sm">Vos</flux:badge>
                        @else
                            <flux:button size="sm" variant="ghost" wire:click="alternarActivo({{ $p->id }})"
                                         wire:confirm="{{ $p->pivot->activo ? '¿Dar de baja a '.$p->name.' en esta escuela? No podrá entrar a sus cursos de acá (si trabaja en otras escuelas, ahí sigue igual).' : '¿Reactivar a '.$p->name.'?' }}">
                                <flux:badge :color="$p->pivot->activo ? 'green' : 'zinc'" size="sm">{{ $p->pivot->activo ? 'Activa' : 'De baja' }}</flux:badge>
                            </flux:button>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="6">Todavía no hay nadie. Invitá a la primera maestra.</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @if ($pendientes->isNotEmpty())
        <div>
            <flux:heading>Invitaciones sin aceptar</flux:heading>
            <ul class="mt-2 space-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                @foreach ($pendientes as $inv)
                    <li class="flex items-center gap-2">
                        {{ $inv->email }} ({{ $inv->rol->etiqueta() }}) —
                        @if ($inv->expires_at->isPast())
                            <span class="text-red-600">venció el {{ $inv->expires_at->format('d/m/Y') }}</span>
                        @else
                            vence el {{ $inv->expires_at->format('d/m/Y') }}
                        @endif
                        <flux:button size="xs" variant="ghost" wire:click="reenviar({{ $inv->id }})">Reenviar</flux:button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
