<?php

use App\Actions\CrearCuenta;
use App\Enums\Rol;
use App\Models\Escuela;
use App\Models\User;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/** Todas las maestras y directivos del sistema, con sus escuelas. El admin crea cuentas desde acá. */
new class extends Component {
    #[Url(as: 'q')]
    public string $buscar = '';

    public array $cuenta = ['name' => '', 'nombre_visible' => '', 'email' => '', 'rol' => 'maestra', 'password' => '', 'escuela_id' => ''];

    public function mount(): void
    {
        $this->authorize('viewAny', Escuela::class);
    }

    public function crear(CrearCuenta $crear): void
    {
        $this->authorize('create', Escuela::class);
        $this->validate(
            collect(CrearCuenta::reglas())->mapWithKeys(fn ($r, $k) => ["cuenta.{$k}" => $r])->all()
                + ['cuenta.escuela_id' => ['required', 'exists:escuelas,id']],
            ['cuenta.email.unique' => 'Ya hay una cuenta con ese email: buscala en la lista y sumala a otra escuela desde su ficha.'],
            ['cuenta.name' => 'nombre', 'cuenta.email' => 'email', 'cuenta.password' => 'contraseña', 'cuenta.escuela_id' => 'escuela'],
        );

        ['user' => $user, 'clave' => $clave] = $crear(Escuela::findOrFail($this->cuenta['escuela_id']), $this->cuenta);

        session()->flash('ok', "Cuenta creada: {$user->name}. Ahora podés asignarle cursos.");
        session()->flash('clave', $clave ? ['email' => $user->email, 'clave' => $clave] : null);
        $this->redirectRoute('admin.usuario', $user, navigate: true);
    }

    public function with(): array
    {
        $q = trim($this->buscar);

        return [
            'personas' => User::where('rol', '!=', Rol::Superadmin->value)
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('name', 'ilike', "%{$q}%")->orWhere('email', 'ilike', "%{$q}%")))
                ->with(['escuelas' => fn ($e) => $e->orderBy('nombre')])
                ->withCount(['cursos' => fn ($c) => $c->whereNull('archivado_at')])
                ->orderBy('name')->limit(200)->get(),
            'escuelas' => Escuela::orderBy('nombre')->get(['id', 'nombre']),
        ];
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Maestras y directivos</flux:heading>
        <flux:text class="mt-1">Todas las cuentas del sistema. Entrá a una persona para sumarla a otras escuelas o asignarle cursos.</flux:text>
    </div>

    @if ($escuelas->isEmpty())
        <flux:callout icon="information-circle" heading="Primero cargá una escuela en “Escuelas”." />
    @else
        <form wire:submit="crear" class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" data-form="nueva-cuenta">
            <flux:heading>Nueva cuenta</flux:heading>
            <div class="grid gap-3 md:grid-cols-3">
                <flux:input wire:model="cuenta.name" label="Nombre y apellido" placeholder="Mariana López" required />
                <flux:input wire:model="cuenta.nombre_visible" label="Se imprime como" placeholder="Seño Mariana" />
                <flux:input wire:model="cuenta.email" type="email" label="Email" required />
                <flux:select wire:model="cuenta.escuela_id" label="Escuela">
                    <flux:select.option value="">Elegí la escuela…</flux:select.option>
                    @foreach ($escuelas as $e)
                        <flux:select.option :value="$e->id">{{ $e->nombre }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="cuenta.rol" label="Rol">
                    <flux:select.option value="maestra">Maestra</flux:select.option>
                    <flux:select.option value="directivo">Directivo</flux:select.option>
                </flux:select>
                <flux:input wire:model="cuenta.password" type="text" label="Contraseña (opcional)" description="Vacía = se genera una." autocomplete="off" />
            </div>
            <flux:button type="submit" variant="primary" icon="user-plus">Crear cuenta</flux:button>
        </form>
    @endif

    <flux:input wire:model.live.debounce.300ms="buscar" icon="magnifying-glass" placeholder="Buscar por nombre o email" class="max-w-sm" />

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Nombre</flux:table.column>
            <flux:table.column>Email</flux:table.column>
            <flux:table.column>Escuelas</flux:table.column>
            <flux:table.column>Cursos abiertos</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($personas as $p)
                <flux:table.row :key="$p->id">
                    <flux:table.cell>
                        <a href="{{ route('admin.usuario', $p) }}" wire:navigate class="font-medium hover:underline">{{ $p->name }}</a>
                        @unless ($p->activo) <flux:badge size="sm" color="zinc">Cuenta desactivada</flux:badge> @endunless
                        <div class="text-xs text-zinc-500">{{ $p->nombre_visible }}</div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $p->email }}</flux:table.cell>
                    <flux:table.cell>
                        @forelse ($p->escuelas as $e)
                            <div @class(['text-sm', 'text-zinc-400 line-through' => ! $e->pivot->activo])>
                                {{ $e->nombre_corto ?: $e->nombre }} · {{ $e->pivot->rol === 'directivo' ? 'Directivo' : 'Maestra' }}
                            </div>
                        @empty
                            <span class="text-sm text-zinc-400">Sin escuela</span>
                        @endforelse
                    </flux:table.cell>
                    <flux:table.cell>{{ $p->cursos_count }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="4">No hay cuentas{{ $buscar ? ' que coincidan' : '' }}.</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
