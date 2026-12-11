<?php

use App\Models\Curso;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * Cerrar el año lectivo de un curso (maestra o dirección) y reabrirlo (solo la
 * dirección). Cerrado, el curso queda de solo lectura: alumnos, diseños y
 * cobros no se tocan, pero se puede ver todo y volver a imprimir.
 */
new class extends Component {
    #[Locked]
    public Curso $curso;

    public function mount(Curso $curso): void
    {
        $this->curso = $curso;
    }

    public function cerrar(): void
    {
        $this->authorize('cerrar', $this->curso);
        $this->curso->update(['cerrado_at' => now(), 'cerrado_por' => auth()->id()]);
        session()->flash('ok', "Se cerró el año {$this->curso->anio_lectivo} de {$this->curso->nombre()}: queda de solo lectura.");
        $this->redirectRoute('cursos.show', $this->curso, navigate: true);
    }

    public function reabrir(): void
    {
        $this->authorize('reabrir', $this->curso);
        $this->curso->update(['cerrado_at' => null, 'cerrado_por' => null]);
        session()->flash('ok', "Se reabrió el año {$this->curso->anio_lectivo} de {$this->curso->nombre()}.");
        $this->redirectRoute('cursos.show', $this->curso, navigate: true);
    }

    /** Archivar: la maestra, con el año cerrado. A los 60 días se borran fotos y PDF. */
    public function archivar(): void
    {
        $this->authorize('archivar', $this->curso);
        $this->curso->update(['archivado_at' => now()]);
        session()->flash('ok', "Se archivó {$this->curso->nombre()} {$this->curso->anio_lectivo}.");
        $this->redirectRoute('cursos.show', $this->curso, navigate: true);
    }

    public function desarchivar(): void
    {
        $this->authorize('desarchivar', $this->curso);
        $this->curso->update(['archivado_at' => null]);
        session()->flash('ok', "Se desarchivó {$this->curso->nombre()} {$this->curso->anio_lectivo}.");
        $this->redirectRoute('cursos.show', $this->curso, navigate: true);
    }
}; ?>

<div class="contents">
    @if ($curso->archivado())
        @can('desarchivar', $curso)
            <flux:button size="xs" variant="ghost" icon="archive-box-x-mark" wire:click="desarchivar">Desarchivar</flux:button>
        @endcan
    @elseif ($curso->cerrado())
        <flux:badge color="amber" size="sm" icon="lock-closed">
            Año cerrado el {{ $curso->cerrado_at->format('d/m/Y') }}{{ $curso->cerradoPor ? ' por '.$curso->cerradoPor->nombre_visible : '' }} · solo lectura
        </flux:badge>
        @can('reabrir', $curso)
            <flux:button size="xs" variant="ghost" icon="lock-open" wire:click="reabrir"
                         wire:confirm="¿Reabrir el año {{ $curso->anio_lectivo }} de {{ $curso->nombre() }}? Se va a poder volver a modificar.">
                Reabrir año
            </flux:button>
        @endcan
        @can('archivar', $curso)
            <flux:button size="xs" variant="ghost" icon="archive-box" wire:click="archivar"
                         wire:confirm="¿Archivar {{ $curso->nombre() }} {{ $curso->anio_lectivo }}? En {{ config('portadas.dias_retencion_archivado') }} días se borran las fotos (de los chicos que no sigan en la escuela) y los PDF generados.">
                Archivar
            </flux:button>
        @endcan
    @elseif (! $curso->archivado())
        @can('cerrar', $curso)
            <flux:modal.trigger name="cerrar-anio">
                <flux:button size="xs" variant="ghost" icon="lock-closed">Cerrar año {{ $curso->anio_lectivo }}</flux:button>
            </flux:modal.trigger>

            <flux:modal name="cerrar-anio" class="md:w-[28rem]">
                <div class="space-y-4">
                    <flux:heading size="lg">¿Cerrar el año {{ $curso->anio_lectivo }} de {{ $curso->nombre() }}?</flux:heading>
                    <flux:text>
                        Después de cerrarlo no se van a poder agregar, sacar ni cambiar alumnos, diseños, cobros, pagos ni gastos de este curso.
                        Se va a poder seguir viendo todo y volver a imprimir las portadas.
                    </flux:text>
                    <flux:text>Si después hace falta corregir algo, la dirección de la escuela puede reabrirlo.</flux:text>
                    <div class="flex justify-end gap-2">
                        <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                        <flux:button variant="primary" icon="lock-closed" wire:click="cerrar">Cerrar año</flux:button>
                    </div>
                </div>
            </flux:modal>
        @endcan
    @endif
</div>
