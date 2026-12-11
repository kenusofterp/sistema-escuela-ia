<?php

use App\Actions\GuardarCurso;
use App\Actions\PromoverCurso;
use App\Enums\Rol;
use App\Enums\Turno;
use App\Models\Curso;
use App\Models\Division;
use App\Models\Grado;
use App\Models\User;
use App\Support\AnioLectivo;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Component;

new class extends Component {
    public Curso $curso;

    public int|string $anio_lectivo;
    public int|string|null $grado_id;
    public string $division;
    public string $turno;
    public int|string|null $user_id;

    /** Alumnos que pasan (todos marcados al empezar). */
    public array $pasan = [];

    /** De los que no pasan, los que repiten (quedan en el mismo grado el año siguiente). */
    public array $repiten = [];

    /** Maestra del curso de los que repiten, si hay que crearlo. */
    public int|string|null $maestraRepiten = null;

    public bool $copiarDisenos = true;

    public bool $copiarCobros = true;

    public function mount(Curso $curso): void
    {
        $this->authorize('update', $curso); // solo el directivo arma los cursos
        $this->curso = $curso->load('maestra');
        $this->anio_lectivo = $curso->anio_lectivo + 1;
        $this->grado_id = $curso->grado->siguiente()->id;
        $this->division = $curso->division;
        $this->turno = $curso->turno->value;
        $this->user_id = $curso->user_id;
        $this->pasan = $curso->inscriptosOrdenados()->pluck('alumno_id')->map(fn ($id) => (string) $id)->all();
    }

    public function promover(PromoverCurso $promover): void
    {
        $this->authorize('update', $this->curso);
        $escuelaId = $this->curso->escuela_id;
        $datos = $this->validate([
            'anio_lectivo' => ['required', 'integer', 'min:'.$this->curso->anio_lectivo + 1, 'max:'.(AnioLectivo::actual() + 2)],
            'grado_id' => ['required', 'integer', Rule::exists('grados', 'id')],
            'division' => ['required', 'string', 'max:10', GuardarCurso::reglaDivision($this->curso->division)],
            'turno' => ['required', Rule::enum(Turno::class)],
            'user_id' => ['nullable', Rule::exists('escuela_user', 'user_id')->where('escuela_id', $escuelaId)->where('rol', Rol::Maestra->value)->where('activo', true)],
            'maestraRepiten' => ['nullable', Rule::exists('escuela_user', 'user_id')->where('escuela_id', $escuelaId)->where('rol', Rol::Maestra->value)->where('activo', true)],
        ]);
        $datos['user_id'] = $datos['user_id'] ?: null;
        $maestraRepiten = $datos['maestraRepiten'] ? (int) $datos['maestraRepiten'] : null;
        unset($datos['maestraRepiten']);

        $todos = $this->curso->inscriptosOrdenados()->pluck('alumno_id');
        $pasan = array_map('intval', $this->pasan);
        $excluir = $todos->reject(fn ($id) => in_array($id, $pasan, true))->values()->all();
        $repiten = array_values(array_intersect(array_map('intval', $this->repiten), $excluir));

        try {
            $nuevo = $promover($this->curso, $datos, auth()->user(), $excluir, $this->copiarDisenos, $this->copiarCobros, $repiten, $maestraRepiten);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        AnioLectivo::elegir($nuevo->anio_lectivo);
        $msj = "Listo: se creó {$nuevo->nombreCompleto()} con ".count($pasan).' alumnos.';
        if ($repiten && ($dest = PromoverCurso::cursoDeRepitentes($this->curso, $nuevo->anio_lectivo))) {
            $msj .= ' '.count($repiten).' '.(count($repiten) === 1 ? 'repite y quedó' : 'repiten y quedaron').' en '.$dest->nombreCompleto().' '.$dest->anio_lectivo.'.';
        }
        session()->flash('ok', $msj);
        $this->redirectRoute('cursos.show', $nuevo, navigate: true);
    }

    public function with(): array
    {
        return [
            'inscriptos' => $this->curso->inscriptosOrdenados(),
            'maestras' => $this->curso->escuela->maestras()->wherePivot('activo', true)->where('users.activo', true)->orderBy('name')->get(),
            'turnos' => Turno::cases(),
            'grados' => Grado::ordenados()->get(),
            'divisiones' => Division::opciones($this->division),
            'cursoRepitentes' => is_numeric($this->anio_lectivo) ? PromoverCurso::cursoDeRepitentes($this->curso, (int) $this->anio_lectivo) : null,
            'cobrosQueSeRepiten' => \App\Actions\Cobros\CopiarConceptosQueSeRepiten::candidatos($this->curso),
        ];
    }
}; ?>

<div class="max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl">Pasar de año: {{ $curso->nombreCompleto() }}</flux:heading>
        <flux:text class="mt-1">
            Se crea el curso del año siguiente con los mismos alumnos (en el mismo orden) y una copia de sus diseños.
            El curso de {{ $curso->anio_lectivo }} no cambia: sus PDF siguen en el historial.
        </flux:text>
    </div>

    <form wire:submit="promover" class="space-y-6">
        <div class="grid gap-3 sm:grid-cols-5">
            <flux:input type="number" wire:model="anio_lectivo" label="Año" />
            <x-campos-grado-division :grados="$grados" :divisiones="$divisiones" />
            <flux:select wire:model="turno" label="Turno" class="sm:col-span-2">
                @foreach ($turnos as $t)
                    <flux:select.option :value="$t->value">{{ $t->etiqueta() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        @error('division') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" /> @enderror

        <flux:select wire:model="user_id" label="Maestra a cargo">
            <flux:select.option value="">— sin asignar —</flux:select.option>
            @foreach ($maestras as $m)
                <flux:select.option :value="$m->id">{{ $m->name }} ({{ $m->nombre_visible }})</flux:select.option>
            @endforeach
        </flux:select>

        <flux:checkbox wire:model="copiarDisenos" label="Copiar los diseños del curso (portadas y hojas grupales)"
                       description="La copia queda a nombre de la maestra del curso nuevo y se puede editar sin tocar la del año anterior." />

        @if ($cobrosQueSeRepiten->isNotEmpty())
            <flux:checkbox wire:model="copiarCobros" label="Copiar los cobros que se repiten todos los años: {{ $cobrosQueSeRepiten->pluck('nombre')->join(', ') }}"
                           description="Pasan con el mismo monto y las fechas del año nuevo (después se puede cambiar el monto). No pasan los pagos ni las excepciones." />
        @endif

        <div>
            <flux:heading>Alumnos que pasan</flux:heading>
            <flux:text class="mb-2 text-sm">Destildá a los que no pasan. Si repiten, marcalo: quedan en {{ $curso->nombre() }} del año siguiente. Si no, se entiende que se fueron de la escuela.</flux:text>
            @error('alumnos')
                <flux:callout variant="danger" icon="exclamation-triangle" heading="Algunos alumnos ya están inscriptos ese año" class="mb-2">
                    <ul class="list-inside list-disc text-sm">@foreach ($errors->get('alumnos') as $m) <li>{{ $m }}</li> @endforeach</ul>
                </flux:callout>
            @enderror
            <div class="grid gap-x-6 gap-y-1 rounded-lg border border-zinc-200 p-3 sm:grid-cols-2 dark:border-zinc-700">
                @forelse ($inscriptos as $ins)
                    <div class="flex flex-wrap items-center gap-x-3 text-sm" wire:key="p-{{ $ins->alumno_id }}">
                        <label class="flex items-center gap-2">
                            <input type="checkbox" wire:model.live="pasan" value="{{ $ins->alumno_id }}" class="rounded">
                            {{ $ins->alumno->apellidoNombre() }}
                            <span class="text-xs text-zinc-500">{{ $ins->alumno->sexo->etiqueta() }}</span>
                        </label>
                        @unless (in_array((string) $ins->alumno_id, array_map('strval', $pasan), true))
                            <label class="flex items-center gap-1 text-xs text-amber-700 dark:text-amber-400">
                                <input type="checkbox" wire:model.live="repiten" value="{{ $ins->alumno_id }}" class="rounded" data-repite="{{ $ins->alumno_id }}">
                                repite
                            </label>
                        @endunless
                    </div>
                @empty
                    <flux:text>El curso no tiene alumnos.</flux:text>
                @endforelse
            </div>

            @php
                $marcadosRepiten = collect($repiten)->map(fn ($id) => (int) $id)
                    ->intersect($inscriptos->pluck('alumno_id'))
                    ->reject(fn ($id) => in_array((string) $id, array_map('strval', $pasan), true));
            @endphp
            @if ($marcadosRepiten->isNotEmpty())
                <flux:callout icon="arrow-path" color="amber" class="mt-3"
                              heading="{{ $marcadosRepiten->count() === 1 ? 'Repite 1 alumno' : 'Repiten '.$marcadosRepiten->count().' alumnos' }}">
                    @if ($cursoRepitentes)
                        <flux:callout.text>Se suman a {{ $cursoRepitentes->nombreCompleto() }} {{ $cursoRepitentes->anio_lectivo }}, que ya existe.</flux:callout.text>
                    @else
                        <flux:callout.text>Se crea {{ $curso->nombreCompleto() }} {{ $anio_lectivo }} y quedan inscriptos ahí. Después se pueden sumar los alumnos nuevos.</flux:callout.text>
                        <flux:select wire:model="maestraRepiten" label="Maestra de ese curso" class="mt-2">
                            <flux:select.option value="">— sin asignar —</flux:select.option>
                            @foreach ($maestras as $m)
                                <flux:select.option :value="$m->id">{{ $m->name }} ({{ $m->nombre_visible }})</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif
                </flux:callout>
            @endif
        </div>

        <div class="flex gap-2">
            <flux:button type="submit" variant="primary" icon="forward">Crear curso {{ $anio_lectivo }}</flux:button>
            <flux:button variant="ghost" :href="route('escuela.cursos')" wire:navigate>Cancelar</flux:button>
        </div>
    </form>
</div>
