<?php

use App\Actions\InscribirAlumno;
use App\Enums\Sexo;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Tema;
use App\Support\Archivos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component {
    public Curso $curso;

    // alta / edición
    public ?int $editandoId = null;
    public string $apellido = '';
    public string $nombre = '';
    public string $sexo = '';
    public string $nombre_grilla = '';

    // agregar alumno ya cargado en la escuela
    public string $buscar = '';

    public function mount(Curso $curso): void
    {
        $this->authorize('view', $curso);
        $this->curso = $curso->load('maestra');
    }

    public function nuevo(?string $sexo = null): void
    {
        $this->authorize('gestionar', $this->curso);
        $this->reset('editandoId', 'apellido', 'nombre', 'nombre_grilla');
        $this->sexo = $sexo ?? '';
        $this->resetValidation();
        $this->modal('alumno')->show();
    }

    public function editar(int $alumnoId): void
    {
        $this->authorize('gestionar', $this->curso);
        $alumno = $this->alumnoDelCurso($alumnoId);
        $this->editandoId = $alumno->id;
        $this->apellido = $alumno->apellido;
        $this->nombre = $alumno->nombre;
        $this->sexo = $alumno->sexo->value;
        $this->nombre_grilla = (string) $alumno->nombre_grilla;
        $this->resetValidation();
        $this->modal('alumno')->show();
    }

    public function guardar(InscribirAlumno $inscribir): void
    {
        $this->authorize('gestionar', $this->curso);

        $datos = $this->validate([
            'apellido' => ['required', 'string', 'max:120'],
            'nombre' => ['required', 'string', 'max:120'],
            'sexo' => ['required', Rule::enum(Sexo::class)],
            'nombre_grilla' => ['nullable', 'string', 'max:40'],
        ], [
            'sexo.required' => 'Elegí si es varón o mujer: define su diseño y su hoja grupal.',
        ]);

        DB::transaction(function () use ($datos, $inscribir) {
            if ($this->editandoId) {
                $alumno = $this->alumnoDelCurso($this->editandoId);
                $this->authorize('update', $alumno);
                $alumno->update($datos);
            } else {
                $alumno = Alumno::create($datos + ['escuela_id' => $this->curso->escuela_id]);
                $inscribir($this->curso, $alumno);
            }
        });

        $this->modal('alumno')->close();
        $this->reset('editandoId', 'apellido', 'nombre', 'nombre_grilla');
    }

    public function inscribirExistente(int $alumnoId, InscribirAlumno $inscribir): void
    {
        $this->authorize('gestionar', $this->curso);
        $alumno = Alumno::findOrFail($alumnoId);
        $inscribir($this->curso, $alumno);
        $this->buscar = '';
    }

    public function quitar(int $alumnoId): void
    {
        $this->authorize('gestionar', $this->curso);
        $this->curso->inscripciones()->where('alumno_id', $alumnoId)->delete();
    }

    /** Diseño puntual para un alumno (null = el del curso según su sexo). */
    public function asignarTema(int $alumnoId, ?string $temaId): void
    {
        $this->authorize('gestionar', $this->curso);
        $temaId = $temaId ? (int) $temaId : null;
        if ($temaId) {
            $this->authorize('view', Tema::findOrFail($temaId));
        }
        $this->curso->inscripciones()->where('alumno_id', $alumnoId)->update(['tema_id' => $temaId]);
    }

    /** Orden manual (arrastrando): guarda la posición de cada alumno de ese sexo. */
    public function ordenar(string $sexo, array $ids): void
    {
        $this->authorize('gestionar', $this->curso);
        $sexo = Sexo::from($sexo);
        $ins = $this->curso->inscripciones()->whereHas('alumno', fn ($q) => $q->where('sexo', $sexo))->get()->keyBy('alumno_id');
        $ids = array_values(array_unique(array_map('intval', $ids)));
        abort_unless(count($ids) === $ins->count() && $ins->has($ids), 422);

        DB::transaction(function () use ($ids, $ins) {
            foreach ($ids as $i => $id) {
                $ins[$id]->update(['orden' => $i + 1]);
            }
        });
    }

    /** Vuelve al orden alfabético (orden 0 = por apellido y nombre). */
    public function ordenAlfabetico(string $sexo): void
    {
        $this->authorize('gestionar', $this->curso);
        $this->curso->inscripciones()->whereHas('alumno', fn ($q) => $q->where('sexo', Sexo::from($sexo)))->update(['orden' => 0]);
    }

    #[On('alumnos-actualizados')]
    public function refrescar(): void {}

    private function alumnoDelCurso(int $alumnoId): Alumno
    {
        return $this->curso->inscripciones()->where('alumno_id', $alumnoId)->firstOrFail()->alumno;
    }

    public function with(): array
    {
        $inscriptos = $this->curso->inscriptosOrdenados();

        $sugeridos = collect();
        if (mb_strlen(trim($this->buscar)) >= 2) {
            $t = '%'.mb_strtolower(trim($this->buscar)).'%';
            $sugeridos = Alumno::query()
                ->where(fn ($q) => $q->whereRaw('lower(apellido) like ?', [$t])->orWhereRaw('lower(nombre) like ?', [$t]))
                ->whereDoesntHave('inscripciones', fn ($q) => $q->where('anio_lectivo', $this->curso->anio_lectivo))
                ->orderBy('apellido')->limit(8)->get();
        }

        return [
            'grupos' => collect(Sexo::cases())->mapWithKeys(fn (Sexo $s) => [
                $s->value => $inscriptos->filter(fn (Inscripcion $i) => $i->alumno->sexo === $s)->values(),
            ]),
            'temas' => Tema::disponiblesPara(auth()->user())->orderBy('nombre')->get(['id', 'nombre', 'escuela_id', 'user_id']),
            'sugeridos' => $sugeridos,
            'puedeEditar' => auth()->user()->can('gestionar', $this->curso),
            'maxGrilla' => \App\Services\GrillaLayout::maximo(),
        ];
    }
}; ?>

<div>
    <x-curso-nav :curso="$curso" />

    @if (session('ok'))
        <flux:callout variant="success" icon="check-circle" :heading="session('ok')" class="mb-4" />
    @endif
    @error('alumno') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" class="mb-4" /> @enderror

    @if ($puedeEditar)
        <div class="mb-6 flex flex-wrap items-end gap-3">
            <flux:button variant="primary" icon="plus" wire:click="nuevo">Agregar alumno</flux:button>
            @if (Route::has('cursos.importar'))
                <flux:button icon="arrow-up-tray" :href="route('cursos.importar', $curso)" wire:navigate>Importar alumnos o fotos</flux:button>
            @endif

            <div class="relative w-72">
                <flux:input wire:model.live.debounce.300ms="buscar" icon="magnifying-glass" placeholder="Agregar alumno ya cargado en la escuela" size="sm" />
                @if ($sugeridos->isNotEmpty())
                    <div class="absolute z-10 mt-1 w-full rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
                        @foreach ($sugeridos as $s)
                            <button type="button" wire:click="inscribirExistente({{ $s->id }})"
                                    class="block w-full px-3 py-2 text-left text-sm hover:bg-zinc-100 dark:hover:bg-zinc-700">
                                {{ $s->apellidoNombre() }} <span class="text-zinc-500">({{ $s->sexo->etiqueta() }})</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif

    <div class="grid gap-8 lg:grid-cols-2">
        @foreach ($grupos as $sexo => $lista)
            @php($s = \App\Enums\Sexo::from($sexo))
            <section>
                <div class="mb-2 flex items-center justify-between">
                    <flux:heading size="lg">{{ $s->plural() }} <span class="text-zinc-500">({{ $lista->count() }})</span></flux:heading>
                    <div class="flex items-center gap-2">
                        @if ($lista->count() > $maxGrilla)
                            <flux:badge color="red" size="sm">Más de {{ $maxGrilla }}: no entran en una hoja grupal</flux:badge>
                        @endif
                        @if ($puedeEditar && $lista->contains(fn ($i) => $i->orden > 0))
                            <flux:button size="xs" variant="ghost" wire:click="ordenAlfabetico('{{ $sexo }}')">Orden alfabético</flux:button>
                        @endif
                    </div>
                </div>

                <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700"
                    data-sexo="{{ $sexo }}" @if ($puedeEditar) x-data x-ordenable="{{ $sexo }}" @endif>
                    @forelse ($lista as $ins)
                        @php($a = $ins->alumno)
                        <li class="flex items-center gap-3 px-3 py-2" wire:key="ins-{{ $ins->id }}" data-alumno="{{ $a->id }}">
                            @if ($puedeEditar)
                                <flux:icon name="bars-3" variant="micro" class="asa cursor-grab text-zinc-400" />
                            @endif
                            <button type="button" class="size-12 shrink-0 overflow-hidden rounded bg-zinc-100 dark:bg-zinc-700"
                                    @if ($puedeEditar) wire:click="$dispatch('abrir-foto', { alumnoId: {{ $a->id }} })" @endif
                                    title="{{ $a->foto_path ? 'Cambiar foto' : 'Subir foto' }}">
                                @if ($a->foto_path)
                                    <img src="{{ Archivos::foto($a) }}" alt="" class="h-full w-full object-cover">
                                @else
                                    <flux:icon name="camera" class="m-auto text-zinc-400" />
                                @endif
                            </button>
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium">{{ $a->apellido }}, {{ $a->nombre }}</div>
                                <div class="text-xs text-zinc-500">En la grilla: {{ $a->nombreGrilla() }}</div>
                            </div>
                            @if ($puedeEditar)
                                <select class="max-w-36 rounded border-zinc-300 bg-transparent py-1 text-xs dark:border-zinc-600"
                                        title="Diseño de su portada"
                                        wire:change="asignarTema({{ $a->id }}, $event.target.value)">
                                    <option value="">Diseño del curso</option>
                                    @foreach ($temas as $t)
                                        <option value="{{ $t->id }}" @selected($ins->tema_id === $t->id)>{{ $t->nombre }}</option>
                                    @endforeach
                                </select>
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editar({{ $a->id }})" />
                                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="quitar({{ $a->id }})"
                                             wire:confirm="¿Quitar a {{ $a->apellidoNombre() }} de este curso? Sus datos y su foto quedan guardados en la escuela." />
                            @endif
                        </li>
                    @empty
                        <li class="px-3 py-6 text-center text-sm text-zinc-500">
                            Sin {{ mb_strtolower($s->plural()) }}.
                            @if ($puedeEditar)
                                <button type="button" class="underline" wire:click="nuevo('{{ $sexo }}')">Agregar</button>
                            @endif
                        </li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>

    <flux:modal name="alumno" class="md:w-[28rem]">
        <form wire:submit="guardar" class="space-y-4">
            <flux:heading size="lg">{{ $editandoId ? 'Editar alumno' : 'Nuevo alumno' }}</flux:heading>
            <flux:input wire:model="apellido" label="Apellido(s)" required />
            <flux:input wire:model="nombre" label="Nombre(s)" required />
            <flux:radio.group wire:model="sexo" label="Sexo" variant="segmented">
                <flux:radio value="varon" label="Varón" />
                <flux:radio value="mujer" label="Mujer" />
            </flux:radio.group>
            <flux:input wire:model="nombre_grilla" label="Nombre en la hoja grupal" description="Si lo dejás vacío se usa el primer nombre." maxlength="40" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    @if (View::exists('livewire.cursos.foto-alumno'))
        <livewire:cursos.foto-alumno :curso="$curso" />
    @endif
</div>
