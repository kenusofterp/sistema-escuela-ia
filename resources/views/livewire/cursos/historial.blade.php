<?php

use App\Models\Curso;
use App\Models\Generacion;
use App\Models\Inscripcion;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Component;

new class extends Component {
    public Curso $curso;

    public function mount(Curso $curso): void
    {
        $this->authorize('view', $curso);
        $this->curso = $curso->load('maestra');
    }

    /** Borra una generación del historial y su archivo: solo la maestra a cargo, con el año abierto. */
    public function borrar(int $id): void
    {
        $generacion = Generacion::where('curso_id', $this->curso->id)->findOrFail($id);
        $this->authorize('gestionar', $this->curso);

        if ($generacion->pdf_path) {
            Storage::disk('local')->delete($generacion->pdf_path);
        }
        $generacion->delete();
    }

    public function with(): array
    {
        // Este curso y los de años anteriores del mismo grupo (cursos donde
        // estuvieron sus alumnos), siempre que el usuario los pueda ver.
        $alumnos = $this->curso->inscripciones()->pluck('alumno_id');
        $anteriores = Inscripcion::whereIn('alumno_id', $alumnos)
            ->where('anio_lectivo', '<', $this->curso->anio_lectivo)->distinct()->pluck('curso_id');

        $cursos = Curso::visiblesPara(auth()->user())
            ->whereIn('id', $anteriores->push($this->curso->id))
            ->with(['maestra', 'generaciones' => fn ($q) => $q->with('user')->latest()])
            ->orderByDesc('anio_lectivo')->get();

        return ['cursos' => $cursos];
    }
}; ?>

<div>
    <x-curso-nav :curso="$curso" />

    <div class="space-y-8">
        @foreach ($cursos as $c)
            <section wire:key="c-{{ $c->id }}">
                <div class="mb-2 flex flex-wrap items-baseline gap-2">
                    <flux:heading size="lg">{{ $c->anio_lectivo }} · {{ $c->nombre() }}</flux:heading>
                    <flux:text>Turno {{ $c->turno->etiqueta() }} · {{ $c->maestra?->nombre_visible ?? 'sin maestra' }}</flux:text>
                    @if ($c->archivado())
                        <flux:badge size="sm" color="zinc">Archivado</flux:badge>
                    @endif
                </div>

                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Fecha</flux:table.column>
                        <flux:table.column>Qué</flux:table.column>
                        <flux:table.column>Hojas</flux:table.column>
                        <flux:table.column>Quién</flux:table.column>
                        <flux:table.column></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($c->generaciones as $g)
                            <flux:table.row :key="$g->id">
                                <flux:table.cell>{{ $g->created_at->format('d/m/Y H:i') }}</flux:table.cell>
                                <flux:table.cell>{{ $g->tipo->etiqueta() }}</flux:table.cell>
                                <flux:table.cell>{{ $g->cantidad_hojas ?? '—' }}</flux:table.cell>
                                <flux:table.cell>{{ $g->user?->nombre_visible ?? $g->user?->name ?? '—' }}</flux:table.cell>
                                <flux:table.cell class="text-right">
                                    @if ($g->lista())
                                        <flux:button size="sm" icon="arrow-down-tray" :href="route('generaciones.descargar', $g)">Descargar</flux:button>
                                    @elseif ($g->estado === 'listo')
                                        <flux:text class="text-xs">Borrado al archivar el curso</flux:text>
                                    @elseif ($g->estado === 'error')
                                        <flux:badge size="sm" color="red">Falló</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="amber">En proceso</flux:badge>
                                    @endif
                                    @can('gestionar', $curso)
                                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="borrar({{ $g->id }})"
                                        wire:confirm="¿Borrar esta generación del historial? Si tiene un archivo, también se borra." aria-label="Borrar" />
                                    @endcan
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="5">Todavía no se generó ningún PDF.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </section>
        @endforeach
    </div>
</div>
