<?php

use App\Actions\IniciarGeneracion;
use App\Enums\Sexo;
use App\Enums\TipoGeneracion;
use App\Exceptions\GrillaExcedida;
use App\Jobs\GenerarPortadasCurso;
use App\Models\Curso;
use App\Models\Generacion;
use App\Services\PlanificadorHojas;
use App\Services\ResolutorTema;
use Livewire\Volt\Component;

new class extends Component {
    public Curso $curso;

    /** "portada:ID" | "grupal:varon" | "grupal:mujer" | "extra:varon" | "extra:mujer" */
    public string $hoja = '';

    public function mount(Curso $curso): void
    {
        $this->authorize('view', $curso);
        $this->curso = $curso->load('maestra');
        $primero = $curso->inscriptosOrdenados()->first();
        $this->hoja = $primero ? 'portada:'.$primero->alumno_id : 'grupal:varon';
    }

    public function generar(string $tipo, IniciarGeneracion $iniciar): void
    {
        $this->authorize('generar', $this->curso);
        $tipo = TipoGeneracion::from($tipo);

        $parametros = [];
        if ($tipo === TipoGeneracion::PortadaAlumno) {
            [$clase, $id] = explode(':', $this->hoja) + [null, null];
            if ($clase !== 'portada') {
                return;
            }
            $parametros['alumno_ids'] = [(int) $id];
        }

        try {
            $iniciar($this->curso, $tipo, auth()->user(), $parametros);
        } catch (GrillaExcedida $e) {
            $this->addError('generar', $e->getMessage().' Mové alumnos a otro curso o generá solo las portadas.');
        }
    }

    /** Genera ya una generación que quedó en cola, sin esperar al worker. */
    public function generarAhora(int $id): void
    {
        $this->authorize('generar', $this->curso);
        $generacion = Generacion::where('curso_id', $this->curso->id)->findOrFail($id);
        if ($generacion->estado === 'pendiente') {
            GenerarPortadasCurso::ahora($generacion);
        }
    }

    public function urlVistaPrevia(): ?string
    {
        [$clase, $valor] = explode(':', $this->hoja) + [null, null];

        return match ($clase) {
            'portada' => route('cursos.vista-previa', [$this->curso, 'hoja' => 'portada', 'alumno' => $valor]),
            'grupal' => route('cursos.vista-previa', [$this->curso, 'hoja' => 'grupal', 'sexo' => $valor]),
            'extra' => route('cursos.vista-previa', [$this->curso, 'hoja' => 'extra', 'sexo' => $valor]),
            default => null,
        };
    }

    public function with(PlanificadorHojas $plan, ResolutorTema $temas): array
    {
        $inscriptos = $this->curso->inscriptosOrdenados();
        $generaciones = Generacion::where('curso_id', $this->curso->id)->with('user')->latest()->limit(8)->get();

        return [
            'inscriptos' => $inscriptos,
            'conExtra' => collect(Sexo::cases())->filter(fn (Sexo $s) => $temas->delCurso($this->curso, $s)->tieneExtra())->values(),
            'cantidades' => collect(Sexo::cases())->mapWithKeys(fn ($s) => [$s->value => $inscriptos->filter(fn ($i) => $i->alumno->sexo === $s)->count()]),
            'excedidos' => $plan->excedidos($this->curso),
            'generaciones' => $generaciones,
            'enCurso' => $generaciones->contains(fn ($g) => in_array($g->estado, ['pendiente', 'procesando'])),
            'puedeGenerar' => auth()->user()->can('generar', $this->curso),
        ];
    }
}; ?>

<div>
    <x-curso-nav :curso="$curso" />

    @if ($inscriptos->isEmpty())
        <flux:callout icon="users" heading="Todavía no hay alumnos en este curso"
                      text="Cargá los alumnos para poder ver y generar las portadas." />
    @else
        <div class="grid gap-6 xl:grid-cols-[1fr_20rem]">
            <div class="space-y-3">
                <flux:select wire:model.live="hoja" label="Vista previa (así se imprime)">
                    <optgroup label="Hojas grupales">
                        @foreach (\App\Enums\Sexo::cases() as $s)
                            <option value="grupal:{{ $s->value }}" @disabled($cantidades[$s->value] === 0)>{{ $s->tituloGrupal() }} ({{ $cantidades[$s->value] }})</option>
                        @endforeach
                    </optgroup>
                    @if ($conExtra->isNotEmpty())
                        <optgroup label="Hoja extra">
                            @foreach ($conExtra as $s)
                                <option value="extra:{{ $s->value }}" @disabled($cantidades[$s->value] === 0)>Hoja extra {{ mb_strtolower($s->plural()) }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                    <optgroup label="Portadas">
                        @foreach ($inscriptos as $ins)
                            <option value="portada:{{ $ins->alumno_id }}">{{ $ins->alumno->apellidoNombre() }}</option>
                        @endforeach
                    </optgroup>
                </flux:select>

                @if ($url = $this->urlVistaPrevia())
                    <div class="aspect-[297/210] w-full overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
                        <iframe src="{{ $url }}" class="h-full w-full bg-zinc-200" wire:key="{{ $hoja }}" title="Vista previa"></iframe>
                    </div>
                @endif
            </div>

            <div class="space-y-4">
                @if ($excedidos)
                    <flux:callout variant="warning" icon="exclamation-triangle" heading="Hoja grupal demasiado grande">
                        <flux:callout.text>
                            @foreach ($excedidos as $sexo => $n)
                                {{ \App\Enums\Sexo::from($sexo)->plural() }}: {{ $n }} alumnos.
                            @endforeach
                            Entran hasta {{ \App\Services\GrillaLayout::maximo() }} por hoja.
                        </flux:callout.text>
                    </flux:callout>
                @endif
                @error('generar') <flux:callout variant="danger" icon="x-circle" :heading="$message" /> @enderror

                @if ($puedeGenerar)
                    <div class="grid gap-2">
                        <flux:button variant="primary" icon="document-arrow-down" wire:click="generar('completo')">
                            Todo el curso (portadas + grupales{{ $conExtra->isNotEmpty() ? ' + hoja extra' : '' }})
                        </flux:button>
                        <flux:button wire:click="generar('portadas_curso')">Todas las portadas del curso</flux:button>
                        <flux:button wire:click="generar('grupales')">Hojas grupales (varones y mujeres){{ $conExtra->isNotEmpty() ? ' + hoja extra' : '' }}</flux:button>
                        <flux:button wire:click="generar('portada_alumno')" :disabled="! str_starts_with($hoja, 'portada:')">
                            Portada de este alumno
                        </flux:button>
                        <flux:button variant="ghost" size="sm" wire:click="generar('zip')">ZIP con un PDF por alumno</flux:button>
                    </div>
                    <flux:text class="text-xs">Orden del PDF: portadas de varones, portadas de mujeres, hoja grupal de varones y hoja grupal de mujeres, y al final la hoja extra de varones y la de mujeres (si las diseñaste). A4 apaisado, sin márgenes.</flux:text>
                @endif

                <div @if ($enCurso) wire:poll.2s @endif>
                    <flux:heading size="sm" class="mb-2">Últimas generaciones</flux:heading>
                    <ul class="space-y-2 text-sm">
                        @forelse ($generaciones as $g)
                            <li class="rounded-lg border border-zinc-200 p-2 dark:border-zinc-700" wire:key="gen-{{ $g->id }}">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-medium">{{ $g->tipo->etiqueta() }}</span>
                                    @if ($g->lista())
                                        <flux:button size="xs" variant="primary" icon="arrow-down-tray" :href="route('generaciones.descargar', $g)">Descargar</flux:button>
                                    @elseif ($g->estado === 'error')
                                        <flux:badge color="red" size="sm">Error</flux:badge>
                                    @elseif ($g->estado === 'listo')
                                        <flux:badge color="zinc" size="sm">Borrado</flux:badge>
                                    @elseif ($g->estado === 'pendiente' && $puedeGenerar)
                                        <flux:button size="xs" variant="primary" icon="play" wire:click="generarAhora({{ $g->id }})"
                                            wire:loading.attr="disabled" wire:target="generarAhora({{ $g->id }})">
                                            <span wire:loading.remove wire:target="generarAhora({{ $g->id }})">Generar ahora</span>
                                            <span wire:loading wire:target="generarAhora({{ $g->id }})">Generando…</span>
                                        </flux:button>
                                    @else
                                        <flux:badge color="amber" size="sm">{{ $g->estado === 'pendiente' ? 'En cola' : 'Generando '.$g->progreso.'%' }}</flux:badge>
                                    @endif
                                </div>
                                <div class="text-xs text-zinc-500">
                                    {{ $g->created_at->format('d/m H:i') }} · {{ $g->user?->name }}
                                    @if ($g->cantidad_hojas) · {{ $g->cantidad_hojas }} hojas @endif
                                </div>
                                @if ($g->estado === 'error')
                                    <div class="mt-1 text-xs text-red-600">{{ \Illuminate\Support\Str::limit($g->error, 200) }}</div>
                                @endif
                            </li>
                        @empty
                            <li class="text-zinc-500">Todavía no se generó nada.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
    @endif
</div>
