<?php

use App\Actions\CrearCuenta;
use App\Actions\GuardarCurso;
use App\Actions\QuitarDeEscuela;
use App\Enums\Rol;
use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;
use App\Support\AnioLectivo;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

/**
 * Ficha de una persona para el administrador: sus datos, en qué escuelas
 * trabaja (y con qué rol) y qué cursos tiene a cargo.
 */
new class extends Component {
    public User $usuario;

    public string $name = '';
    public string $nombre_visible = '';
    public string $email = '';

    public string $escuelaNueva = '';
    public string $rolNuevo = 'maestra';

    public int $anio;
    public string $cursoNuevo = '';

    public function mount(): void
    {
        $this->authorize('update', $this->usuario);
        abort_if($this->usuario->esSuperadmin(), 404);
        $this->fill($this->usuario->only('name', 'email') + ['nombre_visible' => (string) $this->usuario->nombre_visible]);
        $this->anio = AnioLectivo::actual();
    }

    public function guardarDatos(): void
    {
        $this->authorize('update', $this->usuario);
        $d = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'nombre_visible' => ['nullable', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($this->usuario->id)],
        ]);
        $d['email'] = mb_strtolower(trim($d['email']));
        $d['nombre_visible'] = trim($d['nombre_visible']) ?: null;
        $this->usuario->update($d);
        $this->dispatch('datos-guardados');
    }

    public function alternarCuenta(): void
    {
        $this->authorize('update', $this->usuario);
        $this->usuario->update(['activo' => ! $this->usuario->activo]);
    }

    public function nuevaClave(): void
    {
        $this->authorize('update', $this->usuario);
        $clave = CrearCuenta::generarClave();
        $this->usuario->update(['password' => $clave]);
        session()->flash('clave', ['email' => $this->usuario->email, 'clave' => $clave]);
        $this->redirectRoute('admin.usuario', $this->usuario, navigate: true);
    }

    /* -------------------------------------------------------- escuelas */

    public function sumarEscuela(): void
    {
        $this->authorize('update', $this->usuario);
        $this->validate([
            'escuelaNueva' => ['required', 'exists:escuelas,id'],
            'rolNuevo' => ['required', Rule::in([Rol::Maestra->value, Rol::Directivo->value])],
        ], [], ['escuelaNueva' => 'escuela']);
        $this->usuario->sumarAEscuela(Escuela::findOrFail($this->escuelaNueva), Rol::from($this->rolNuevo));
        $this->reset('escuelaNueva', 'rolNuevo');
    }

    public function cambiarRol(int $escuelaId, string $rol): void
    {
        $this->authorize('update', $this->usuario);
        $this->usuario->cambiarRolEn($this->escuela($escuelaId), Rol::from($rol) === Rol::Directivo ? Rol::Directivo : Rol::Maestra);
    }

    public function alternarEscuela(int $escuelaId): void
    {
        $this->authorize('update', $this->usuario);
        $actual = $this->escuela($escuelaId)->pivot->activo;
        $this->usuario->escuelas()->updateExistingPivot($escuelaId, ['activo' => ! $actual]);
    }

    public function quitarEscuela(int $escuelaId): void
    {
        $this->authorize('update', $this->usuario);
        app(QuitarDeEscuela::class)($this->usuario, $this->escuela($escuelaId));
    }

    private function escuela(int $id): Escuela
    {
        return $this->usuario->escuelas()->whereKey($id)->firstOrFail();
    }

    /* ---------------------------------------------------------- cursos */

    /** La pone a cargo de un curso (de una escuela donde es maestra activa). */
    public function asignarCurso(): void
    {
        $this->authorize('update', $this->usuario);
        $this->resetErrorBag();
        $this->validate(['cursoNuevo' => ['required', 'integer']], [], ['cursoNuevo' => 'curso']);
        $curso = Curso::whereIn('escuela_id', $this->escuelasMaestra()->pluck('escuelas.id'))
            ->whereNull('archivado_at')->find($this->cursoNuevo);
        if (! $curso) {
            $this->addError('cursoNuevo', 'Ese curso no es de una escuela donde sea maestra.');

            return;
        }
        $this->guardar($curso, $this->usuario->id);
        $this->reset('cursoNuevo');
    }

    public function soltarCurso(int $cursoId): void
    {
        $this->resetErrorBag();
        $this->authorize('update', $this->usuario);
        $curso = Curso::where('user_id', $this->usuario->id)->findOrFail($cursoId);
        $this->guardar($curso, null);
    }

    private function guardar(Curso $curso, ?int $userId): void
    {
        app(GuardarCurso::class)($curso->escuela, $curso->anio_lectivo, [
            'grado_id' => $curso->grado_id, 'division' => $curso->division, 'turno' => $curso->turno->value, 'user_id' => $userId,
        ], $curso);
    }

    private function escuelasMaestra()
    {
        return $this->usuario->escuelas()->wherePivot('rol', Rol::Maestra->value)->wherePivot('activo', true);
    }

    public function with(): array
    {
        $this->usuario->refresh();
        $suyas = $this->usuario->escuelas()->orderBy('nombre')->get();
        $deMaestra = $this->escuelasMaestra()->pluck('escuelas.id');

        return [
            'escuelas' => $suyas,
            'otrasEscuelas' => Escuela::whereNotIn('id', $suyas->pluck('id'))->orderBy('nombre')->get(['id', 'nombre']),
            'cursos' => Curso::where('user_id', $this->usuario->id)->with('escuela')
                ->orderByDesc('anio_lectivo')->ordenados()->get(),
            'disponibles' => Curso::whereIn('escuela_id', $deMaestra)->delAnio($this->anio)->whereNull('archivado_at')
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $this->usuario->id))
                ->with('escuela', 'maestra')->orderBy('escuela_id')->ordenados()->get(),
            'anios' => AnioLectivo::opciones(),
        ];
    }
}; ?>

<div class="space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:link :href="route('admin.usuarios')" wire:navigate class="text-sm">← Maestras y directivos</flux:link>
            <flux:heading size="xl" class="mt-1">{{ $usuario->name }}</flux:heading>
            <flux:text>{{ $usuario->email }}</flux:text>
        </div>
        <div class="flex gap-2">
            <flux:button size="sm" icon="key" wire:click="nuevaClave"
                         wire:confirm="¿Generar una contraseña nueva para {{ $usuario->name }}? La anterior deja de funcionar.">Nueva contraseña</flux:button>
            <flux:button size="sm" variant="ghost" wire:click="alternarCuenta"
                         wire:confirm="{{ $usuario->activo ? '¿Desactivar la cuenta? No va a poder entrar en ninguna escuela.' : '¿Reactivar la cuenta?' }}">
                <flux:badge :color="$usuario->activo ? 'green' : 'zinc'">{{ $usuario->activo ? 'Cuenta activa' : 'Cuenta desactivada' }}</flux:badge>
            </flux:button>
        </div>
    </div>

    @if (session('ok'))
        <flux:callout variant="success" icon="check-circle" :heading="session('ok')" />
    @endif
    @if (session('clave'))
        <x-clave-generada :email="session('clave')['email']" :clave="session('clave')['clave']" />
    @endif

    <div class="grid gap-8 lg:grid-cols-2">
        {{-- Datos --}}
        <form wire:submit="guardarDatos" class="space-y-3">
            <flux:heading size="lg">Datos</flux:heading>
            <flux:input wire:model="name" label="Nombre y apellido" required />
            <flux:input wire:model="nombre_visible" label="Se imprime como" placeholder="Seño Mariana" />
            <flux:input wire:model="email" type="email" label="Email (para entrar)" required />
            <div class="flex items-center gap-3">
                <flux:button type="submit" variant="primary">Guardar</flux:button>
                <x-action-message on="datos-guardados">Guardado.</x-action-message>
            </div>
        </form>

        {{-- Escuelas --}}
        <div class="space-y-3">
            <flux:heading size="lg">Escuelas</flux:heading>
            <div class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($escuelas as $e)
                    <div class="flex flex-wrap items-center gap-2 p-2" wire:key="e{{ $e->id }}" data-escuela="{{ $e->id }}">
                        <a href="{{ route('admin.escuela', $e) }}" wire:navigate class="flex-1 font-medium hover:underline">{{ $e->nombre }}</a>
                        <select wire:change="cambiarRol({{ $e->id }}, $event.target.value)" class="rounded border-zinc-300 bg-transparent py-1 text-sm dark:border-zinc-600">
                            <option value="maestra" @selected($e->pivot->rol === 'maestra')>Maestra</option>
                            <option value="directivo" @selected($e->pivot->rol === 'directivo')>Directivo</option>
                        </select>
                        <flux:button size="sm" variant="ghost" wire:click="alternarEscuela({{ $e->id }})">
                            <flux:badge size="sm" :color="$e->pivot->activo ? 'green' : 'zinc'">{{ $e->pivot->activo ? 'Activa' : 'De baja' }}</flux:badge>
                        </flux:button>
                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="quitarEscuela({{ $e->id }})"
                                     wire:confirm="¿Sacarla de {{ $e->nombre }}? Sus cursos abiertos de esa escuela quedan sin maestra." title="Quitar de la escuela" />
                    </div>
                @empty
                    <div class="p-3 text-sm text-zinc-500">No está en ninguna escuela: no va a poder entrar.</div>
                @endforelse
            </div>
            @if ($otrasEscuelas->isNotEmpty())
                <form wire:submit="sumarEscuela" class="flex flex-wrap items-end gap-2" data-form="sumar-escuela">
                    <flux:select wire:model="escuelaNueva" label="Sumar a otra escuela" class="min-w-56 flex-1">
                        <flux:select.option value="">Elegí…</flux:select.option>
                        @foreach ($otrasEscuelas as $e)
                            <flux:select.option :value="$e->id">{{ $e->nombre }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="rolNuevo" class="w-36">
                        <flux:select.option value="maestra">Maestra</flux:select.option>
                        <flux:select.option value="directivo">Directivo</flux:select.option>
                    </flux:select>
                    <flux:button type="submit" icon="plus">Sumar</flux:button>
                </form>
            @endif
        </div>
    </div>

    {{-- Cursos --}}
    <div class="space-y-3">
        <flux:heading size="lg">Cursos a cargo</flux:heading>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Año</flux:table.column>
                <flux:table.column>Escuela</flux:table.column>
                <flux:table.column>Curso</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($cursos as $c)
                    <flux:table.row :key="'c'.$c->id">
                        <flux:table.cell>{{ $c->anio_lectivo }}</flux:table.cell>
                        <flux:table.cell>{{ $c->escuela->nombre_corto ?: $c->escuela->nombre }}</flux:table.cell>
                        <flux:table.cell>
                            {{ $c->nombreCompleto() }}
                            @if ($c->archivado()) <flux:badge size="sm" color="zinc">Archivado</flux:badge> @endif
                        </flux:table.cell>
                        <flux:table.cell class="text-right">
                            @unless ($c->archivado())
                                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="soltarCurso({{ $c->id }})"
                                             wire:confirm="¿Sacarla de {{ $c->nombre() }}? El curso queda sin maestra.">Sacar</flux:button>
                            @endunless
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="4">No tiene cursos a cargo.</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <form wire:submit="asignarCurso" class="flex flex-wrap items-end gap-2" data-form="asignar-curso">
            <flux:select wire:model.live="anio" label="Año" class="w-28">
                @foreach ($anios as $a)
                    <flux:select.option :value="$a">{{ $a }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="cursoNuevo" label="Asignarle un curso" class="min-w-72 flex-1">
                <flux:select.option value="">{{ $disponibles->isEmpty() ? 'No hay cursos para asignar en '.$anio : 'Elegí el curso…' }}</flux:select.option>
                @foreach ($disponibles as $c)
                    <flux:select.option :value="$c->id">
                        {{ $c->escuela->nombre_corto ?: $c->escuela->nombre }} · {{ $c->nombreCompleto() }}{{ $c->maestra ? ' (hoy: '.$c->maestra->name.')' : '' }}
                    </flux:select.option>
                @endforeach
            </flux:select>
            <flux:button type="submit" variant="primary" icon="plus">Asignar</flux:button>
        </form>
        <flux:error name="cursoNuevo" />
        <flux:text class="text-xs">Aparecen los cursos de las escuelas donde es maestra. Los cursos nuevos se crean en la ficha de la escuela, pestaña “Cursos”.</flux:text>
    </div>
</div>
