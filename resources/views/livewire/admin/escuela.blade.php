<?php

use App\Actions\CrearCuenta;
use App\Actions\GuardarCurso;
use App\Actions\GuardarLogoEscuela;
use App\Actions\InvitarUsuario;
use App\Actions\QuitarDeEscuela;
use App\Enums\Rol;
use App\Enums\Turno;
use App\Models\Curso;
use App\Models\Division;
use App\Models\Escuela;
use App\Models\Grado;
use App\Models\Invitacion;
use App\Models\User;
use App\Support\AnioLectivo;
use App\Support\Archivos;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * El administrador del sistema gestiona una escuela completa: datos y logo,
 * equipo (crear cuentas, invitar, roles, bajas) y cursos con su maestra.
 */
new class extends Component {
    use WithFileUploads;

    public Escuela $escuela;

    #[Url(as: 'ver')]
    public string $pestana = 'equipo';

    // Datos
    public string $nombre = '';
    public string $nombre_corto = '';
    public string $localidad = '';
    public $logo = null;

    // Equipo
    public array $cuenta = ['name' => '', 'nombre_visible' => '', 'email' => '', 'rol' => 'maestra', 'password' => ''];
    public string $emailSumar = '';
    public string $rolSumar = 'maestra';

    // Cursos
    public int $anio;
    public ?int $editandoId = null;
    public int|string|null $grado_id = ''; // '' (no null) para que el select muestre "Elegí…" y no Jardín, que es la primera opción
    public string $division = '';
    public string $turno = 'manana';
    public int|string|null $user_id = null;

    public function mount(): void
    {
        $this->authorize('update', $this->escuela);
        $this->fill($this->escuela->only('nombre', 'nombre_corto', 'localidad'));
        $this->anio = AnioLectivo::actual();
    }

    /* ---------------------------------------------------------- datos */

    public function guardarDatos(): void
    {
        $this->authorize('update', $this->escuela);
        $this->escuela->update($this->validate([
            'nombre' => ['required', 'string', 'max:160'],
            'nombre_corto' => ['nullable', 'string', 'max:60'],
            'localidad' => ['nullable', 'string', 'max:120'],
        ]));
        $this->dispatch('escuela-guardada');
    }

    public function updatedLogo(GuardarLogoEscuela $guardar): void
    {
        $this->authorize('update', $this->escuela);
        $this->validate([
            'logo' => ['required', 'file', 'max:3072', 'mimes:png,svg', 'mimetypes:image/png,image/svg+xml,image/svg,text/xml,text/plain'],
        ], ['logo.mimes' => 'El logo tiene que ser PNG o SVG.']);
        $guardar($this->escuela, $this->logo);
        $this->logo = null;
        $this->dispatch('logo-guardado');
    }

    public function alternarActiva(): void
    {
        $this->authorize('update', $this->escuela);
        $this->escuela->update(['activa' => ! $this->escuela->activa]);
    }

    /* --------------------------------------------------------- equipo */

    public function crearCuenta(CrearCuenta $crear): void
    {
        $this->authorize('update', $this->escuela);
        $this->validate(
            collect(CrearCuenta::reglas())->mapWithKeys(fn ($r, $k) => ["cuenta.{$k}" => $r])->all(),
            ['cuenta.email.unique' => 'Ya hay una cuenta con ese email: usá “Sumar por email”.'],
            ['cuenta.name' => 'nombre', 'cuenta.email' => 'email', 'cuenta.password' => 'contraseña'],
        );

        ['user' => $user, 'clave' => $clave] = $crear($this->escuela, $this->cuenta);

        session()->flash('ok', "Cuenta creada: {$user->name} ({$user->email}).");
        session()->flash('clave', $clave ? ['email' => $user->email, 'clave' => $clave] : null);
        $this->reset('cuenta');
    }

    public function sumarPorEmail(InvitarUsuario $invitar): void
    {
        $this->authorize('update', $this->escuela);
        $this->validate([
            'emailSumar' => ['required', 'email'],
            'rolSumar' => ['required', Rule::in([Rol::Maestra->value, Rol::Directivo->value])],
        ], [], ['emailSumar' => 'email']);

        $inv = $invitar($this->escuela, $this->emailSumar, Rol::from($this->rolSumar), auth()->user());
        session()->flash('ok', $inv
            ? "No había cuenta con {$this->emailSumar}: le mandamos una invitación para crearla."
            : "{$this->emailSumar} ya tenía cuenta: quedó sumada a esta escuela.");
        session()->flash('link', $inv?->link);
        $this->reset('emailSumar', 'rolSumar');
    }

    public function cambiarRol(User $persona, string $rol): void
    {
        $this->authorize('update', $this->escuela);
        $persona->cambiarRolEn($this->escuela, Rol::from($rol) === Rol::Directivo ? Rol::Directivo : Rol::Maestra);
    }

    public function alternarActivo(User $persona): void
    {
        $this->authorize('update', $this->escuela);
        $actual = $persona->escuelas()->whereKey($this->escuela->id)->firstOrFail()->pivot->activo;
        $persona->escuelas()->updateExistingPivot($this->escuela->id, ['activo' => ! $actual]);
    }

    public function quitar(User $persona): void
    {
        $this->authorize('update', $this->escuela);
        app(QuitarDeEscuela::class)($persona, $this->escuela);
        session()->flash('ok', "{$persona->name} ya no está en {$this->escuela->nombre}.");
    }

    public function nuevaClave(User $persona): void
    {
        $this->authorize('update', $persona);
        abort_unless($persona->escuelas()->whereKey($this->escuela->id)->exists(), 404);
        $clave = CrearCuenta::generarClave();
        $persona->update(['password' => $clave]);
        session()->flash('clave', ['email' => $persona->email, 'clave' => $clave]);
    }

    /* --------------------------------------------------------- cursos */

    public function nuevoCurso(): void
    {
        $this->reset('editandoId', 'grado_id', 'division', 'turno', 'user_id');
        $this->resetValidation();
        $this->modal('curso-admin')->show();
    }

    public function editarCurso(int $id): void
    {
        $curso = $this->curso($id);
        $this->editandoId = $curso->id;
        $this->grado_id = $curso->grado_id;
        $this->division = $curso->division;
        $this->turno = $curso->turno->value;
        $this->user_id = $curso->user_id;
        $this->resetValidation();
        $this->modal('curso-admin')->show();
    }

    public function guardarCurso(GuardarCurso $guardar): void
    {
        $this->resetErrorBag();
        $this->authorize('update', $this->escuela);
        $curso = $this->editandoId ? $this->curso($this->editandoId) : null;
        $guardar($this->escuela, $this->anio, $this->only('grado_id', 'division', 'turno', 'user_id'), $curso);
        $this->modal('curso-admin')->close();
    }

    /** Asignación rápida desde la tabla. */
    public function asignar(int $cursoId, $userId): void
    {
        $this->resetErrorBag();
        $curso = $this->curso($cursoId);
        app(GuardarCurso::class)($this->escuela, $curso->anio_lectivo, [
            'grado_id' => $curso->grado_id, 'division' => $curso->division, 'turno' => $curso->turno->value, 'user_id' => $userId ?: null,
        ], $curso);
    }

    public function borrarCurso(int $id): void
    {
        $curso = $this->curso($id);
        $this->authorize('delete', $curso);
        $curso->delete();
    }

    private function curso(int $id): Curso
    {
        $this->authorize('update', $this->escuela);

        return Curso::where('escuela_id', $this->escuela->id)->findOrFail($id);
    }

    public function with(): array
    {
        $this->escuela->refresh();

        return [
            'urlLogo' => Archivos::logo($this->escuela),
            'equipo' => $this->escuela->miembros()
                ->withCount(['cursos' => fn ($q) => $q->where('escuela_id', $this->escuela->id)->whereNull('archivado_at')])
                ->withCount('escuelas')
                ->orderByRaw("case escuela_user.rol when 'directivo' then 0 else 1 end")->orderBy('name')->get(),
            'pendientes' => Invitacion::where('escuela_id', $this->escuela->id)->whereNull('accepted_at')->latest()->get(),
            'cursos' => Curso::where('escuela_id', $this->escuela->id)->with('maestra')->delAnio($this->anio)
                ->ordenados()->get(),
            'maestras' => $this->escuela->maestras()->wherePivot('activo', true)->where('users.activo', true)->orderBy('name')->get(),
            'turnos' => Turno::cases(),
            'grados' => Grado::ordenados()->get(),
            'divisiones' => Division::opciones($this->division),
            'anios' => AnioLectivo::opciones(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:link :href="route('admin.escuelas')" wire:navigate class="text-sm">← Todas las escuelas</flux:link>
            <flux:heading size="xl" class="mt-1">{{ $escuela->nombre }}</flux:heading>
            <flux:text>{{ $escuela->localidad }}</flux:text>
        </div>
        <flux:button size="sm" variant="ghost" wire:click="alternarActiva"
                     wire:confirm="{{ $escuela->activa ? '¿Desactivar la escuela? Nadie de esta escuela va a poder entrar.' : '¿Activar la escuela?' }}">
            <flux:badge :color="$escuela->activa ? 'green' : 'zinc'">{{ $escuela->activa ? 'Activa' : 'Inactiva' }}</flux:badge>
        </flux:button>
    </div>

    <flux:navbar class="border-b border-zinc-200 dark:border-zinc-700">
        <flux:navbar.item icon="users" wire:click="$set('pestana', 'equipo')" :current="$pestana === 'equipo'" data-pestana="equipo">Maestras y directivos</flux:navbar.item>
        <flux:navbar.item icon="rectangle-stack" wire:click="$set('pestana', 'cursos')" :current="$pestana === 'cursos'" data-pestana="cursos">Cursos</flux:navbar.item>
        <flux:navbar.item icon="building-office" wire:click="$set('pestana', 'datos')" :current="$pestana === 'datos'" data-pestana="datos">Datos y logo</flux:navbar.item>
    </flux:navbar>

    @if (session('ok'))
        <flux:callout variant="success" icon="check-circle" :heading="session('ok')" />
    @endif
    @if (session('link'))
        <x-link-invitacion :link="session('link')" />
    @endif
    @if (session('clave'))
        <x-clave-generada :email="session('clave')['email']" :clave="session('clave')['clave']" />
    @endif

    {{-- ============================================================ EQUIPO --}}
    @if ($pestana === 'equipo')
        <div class="grid gap-6 lg:grid-cols-2">
            <form wire:submit="crearCuenta" class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" data-form="crear-cuenta">
                <flux:heading>Crear cuenta</flux:heading>
                <flux:text class="text-sm">La cuenta queda lista para usar y se le pueden asignar cursos enseguida. Pasale el email y la contraseña.</flux:text>
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:input wire:model="cuenta.name" label="Nombre y apellido" placeholder="Mariana López" required />
                    <flux:input wire:model="cuenta.nombre_visible" label="Se imprime como" placeholder="Seño Mariana" />
                    <flux:input wire:model="cuenta.email" type="email" label="Email" required />
                    <flux:select wire:model="cuenta.rol" label="Rol en esta escuela">
                        <flux:select.option value="maestra">Maestra</flux:select.option>
                        <flux:select.option value="directivo">Directivo</flux:select.option>
                    </flux:select>
                </div>
                <flux:input wire:model="cuenta.password" type="text" label="Contraseña (opcional)" description="Si la dejás vacía se genera una." autocomplete="off" />
                <flux:button type="submit" variant="primary" icon="user-plus">Crear cuenta</flux:button>
            </form>

            <form wire:submit="sumarPorEmail" class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" data-form="sumar">
                <flux:heading>Sumar por email</flux:heading>
                <flux:text class="text-sm">Si la persona ya tiene cuenta (por ejemplo, trabaja en otra escuela), queda sumada a esta con la misma cuenta. Si no, le llega una invitación para crearla ella misma.</flux:text>
                <flux:input wire:model="emailSumar" type="email" label="Email" required />
                <flux:select wire:model="rolSumar" label="Rol en esta escuela">
                    <flux:select.option value="maestra">Maestra</flux:select.option>
                    <flux:select.option value="directivo">Directivo</flux:select.option>
                </flux:select>
                <flux:button type="submit" icon="envelope">Sumar o invitar</flux:button>
            </form>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Nombre</flux:table.column>
                <flux:table.column>Email</flux:table.column>
                <flux:table.column>Rol</flux:table.column>
                <flux:table.column>Cursos</flux:table.column>
                <flux:table.column>Estado</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($equipo as $p)
                    <flux:table.row :key="'p'.$p->id">
                        <flux:table.cell>
                            <a href="{{ route('admin.usuario', $p) }}" wire:navigate class="font-medium hover:underline">{{ $p->name }}</a>
                            <div class="text-xs text-zinc-500">{{ $p->nombre_visible }}</div>
                            @if ($p->escuelas_count > 1)
                                <flux:badge size="sm" color="blue">también en {{ $p->escuelas_count - 1 }} escuela{{ $p->escuelas_count > 2 ? 's' : '' }} más</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $p->email }}</flux:table.cell>
                        <flux:table.cell>
                            <select wire:change="cambiarRol({{ $p->id }}, $event.target.value)" data-rol="{{ $p->id }}"
                                    class="rounded border-zinc-300 bg-transparent py-1 text-sm dark:border-zinc-600">
                                <option value="maestra" @selected($p->pivot->rol === 'maestra')>Maestra</option>
                                <option value="directivo" @selected($p->pivot->rol === 'directivo')>Directivo</option>
                            </select>
                        </flux:table.cell>
                        <flux:table.cell>{{ $p->cursos_count }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:button size="sm" variant="ghost" wire:click="alternarActivo({{ $p->id }})">
                                <flux:badge :color="$p->pivot->activo ? 'green' : 'zinc'" size="sm">{{ $p->pivot->activo ? 'Activa' : 'De baja' }}</flux:badge>
                            </flux:button>
                        </flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:button size="sm" variant="ghost" icon="key" wire:click="nuevaClave({{ $p->id }})"
                                         wire:confirm="¿Generar una contraseña nueva para {{ $p->name }}? La anterior deja de funcionar.">Nueva contraseña</flux:button>
                            <flux:button size="sm" variant="ghost" icon="user-minus" wire:click="quitar({{ $p->id }})"
                                         wire:confirm="¿Sacar a {{ $p->name }} de {{ $escuela->nombre }}? Sus cursos abiertos de esta escuela quedan sin maestra. Si trabaja en otras escuelas, ahí sigue igual.">Quitar</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="6">Todavía no hay nadie en esta escuela.</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        @if ($pendientes->isNotEmpty())
            <div>
                <flux:heading>Invitaciones sin aceptar</flux:heading>
                <ul class="mt-2 space-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                    @foreach ($pendientes as $inv)
                        <li>{{ $inv->email }} ({{ $inv->rol->etiqueta() }}) — {{ $inv->expires_at->isPast() ? 'venció' : 'vence' }} el {{ $inv->expires_at->format('d/m/Y') }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif

    {{-- ============================================================ CURSOS --}}
    @if ($pestana === 'cursos')
        <div class="flex flex-wrap items-end justify-between gap-3">
            <flux:select wire:model.live="anio" label="Año lectivo" class="w-40">
                @foreach ($anios as $a)
                    <flux:select.option :value="$a">{{ $a }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:button variant="primary" icon="plus" wire:click="nuevoCurso">Nuevo curso {{ $anio }}</flux:button>
        </div>
        @if ($maestras->isEmpty())
            <flux:callout icon="information-circle" heading="Esta escuela todavía no tiene maestras: creá una cuenta en “Maestras y directivos” para poder asignarla a los cursos." />
        @endif

        <flux:table>
            <flux:table.columns>
                <flux:table.column>Curso</flux:table.column>
                <flux:table.column>Turno</flux:table.column>
                <flux:table.column>Maestra a cargo</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($cursos as $curso)
                    <flux:table.row :key="'c'.$curso->id">
                        <flux:table.cell class="font-medium">
                            {{ $curso->nombre() }}
                            @if ($curso->archivado())
                                <flux:badge size="sm" color="zinc" class="ml-1">Archivado</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $curso->turno->etiqueta() }}</flux:table.cell>
                        <flux:table.cell>
                            <select wire:change="asignar({{ $curso->id }}, $event.target.value)" data-asignar="{{ $curso->id }}" @disabled($curso->archivado())
                                    class="rounded border-zinc-300 bg-transparent py-1 text-sm dark:border-zinc-600">
                                <option value="">— sin asignar —</option>
                                @foreach ($maestras as $m)
                                    <option value="{{ $m->id }}" @selected($curso->user_id === $m->id)>{{ $m->name }}{{ $m->nombre_visible ? ' ('.$m->nombre_visible.')' : '' }}</option>
                                @endforeach
                                @if ($curso->maestra && ! $maestras->contains($curso->maestra))
                                    <option value="{{ $curso->user_id }}" selected>{{ $curso->maestra->name }} (de baja)</option>
                                @endif
                            </select>
                        </flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editarCurso({{ $curso->id }})" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="borrarCurso({{ $curso->id }})"
                                         wire:confirm="¿Borrar el curso {{ $curso->nombre() }} {{ $anio }}? Se borran también sus inscripciones." />
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="4">No hay cursos cargados para {{ $anio }}.</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <flux:modal name="curso-admin" class="md:w-96">
            <form wire:submit="guardarCurso" class="space-y-4">
                <flux:heading size="lg">{{ $editandoId ? 'Editar curso' : 'Nuevo curso '.$anio }}</flux:heading>
                <div class="grid grid-cols-2 gap-3">
                    <x-campos-grado-division :grados="$grados" :divisiones="$divisiones" />
                </div>
                <flux:select wire:model="turno" label="Turno">
                    @foreach ($turnos as $t)
                        <flux:select.option :value="$t->value">{{ $t->etiqueta() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="user_id" label="Maestra a cargo">
                    <flux:select.option value="">— sin asignar —</flux:select.option>
                    @foreach ($maestras as $m)
                        <flux:select.option :value="$m->id">{{ $m->name }}{{ $m->nombre_visible ? ' ('.$m->nombre_visible.')' : '' }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="user_id" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    {{-- ============================================================= DATOS --}}
    @if ($pestana === 'datos')
        <div class="max-w-xl space-y-8">
            <form wire:submit="guardarDatos" class="space-y-4">
                <flux:input wire:model="nombre" label="Nombre completo" required />
                <flux:input wire:model="nombre_corto" label="Nombre corto" />
                <flux:input wire:model="localidad" label="Localidad" />
                <div class="flex items-center gap-4">
                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                    <x-action-message on="escuela-guardada">Guardado.</x-action-message>
                </div>
            </form>

            <div class="space-y-3">
                <flux:heading>Logo</flux:heading>
                <div class="flex items-center gap-4">
                    <div class="flex size-28 items-center justify-center rounded-lg border border-dashed border-zinc-300 p-2 dark:border-zinc-600">
                        @if ($urlLogo)
                            <img src="{{ $urlLogo }}" alt="Logo" class="max-h-full max-w-full object-contain">
                        @else
                            <flux:icon name="photo" class="text-zinc-400" />
                        @endif
                    </div>
                    <div class="space-y-1">
                        <input type="file" wire:model="logo" accept=".png,.svg,image/png,image/svg+xml" class="text-sm">
                        <flux:text class="text-xs">PNG o SVG, fondo transparente recomendado. Máx. 3 MB.</flux:text>
                        <x-action-message on="logo-guardado">Logo actualizado.</x-action-message>
                        @error('logo') <flux:text class="text-sm text-red-600">{{ $message }}</flux:text> @enderror
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
