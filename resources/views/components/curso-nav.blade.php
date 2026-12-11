@props(['curso', 'activo' => null])

@php
    $secciones = [
        ['cursos.show', 'Alumnos', 'users'],
        ['cursos.disenos', 'Diseños', 'paint-brush'],
        ['cursos.generar', 'Generar PDF', 'printer'],
        ['cursos.historial', 'Historial', 'clock'],
        ['cursos.cobros', 'Cobros', 'banknotes'],
    ];
@endphp

<div class="mb-6 space-y-3">
    <div class="flex flex-wrap items-baseline gap-x-3">
        <flux:heading size="xl">{{ $curso->nombre() }} · {{ $curso->anio_lectivo }}</flux:heading>
        <flux:text>Turno {{ $curso->turno->etiqueta() }} · {{ $curso->maestra?->nombre_visible ?? 'Sin maestra asignada' }}</flux:text>
        @if ($curso->archivado())
            <flux:badge color="zinc" size="sm">Archivado (solo lectura)</flux:badge>
        @endif
        <livewire:cursos.cierre-anio :curso="$curso" :key="'cierre-'.$curso->id.'-'.($curso->cerrado_at?->timestamp ?? 0)" />
    </div>
    <nav class="flex flex-wrap gap-1 border-b border-zinc-200 dark:border-zinc-700">
        @foreach ($secciones as [$ruta, $etiqueta, $icono])
            @if (Route::has($ruta))
                <a href="{{ route($ruta, $curso) }}" wire:navigate
                   @class([
                       '-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm',
                       'border-zinc-800 font-medium dark:border-white' => $activo ? $activo === $ruta : request()->routeIs($ruta, $ruta.'.*'),
                       'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-white' => $activo ? $activo !== $ruta : ! request()->routeIs($ruta, $ruta.'.*'),
                   ])>
                    <flux:icon :name="$icono" variant="micro" /> {{ $etiqueta }}
                </a>
            @endif
        @endforeach
    </nav>
</div>
