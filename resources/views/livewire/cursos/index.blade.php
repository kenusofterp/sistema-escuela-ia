<?php

use App\Models\Curso;
use App\Support\AnioLectivo;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component {
    public int $anio;

    public function mount(): void
    {
        $this->anio = AnioLectivo::actual();
    }

    #[On('anio-cambiado')]
    public function cambiarAnio(int $anio): void
    {
        $this->anio = $anio;
    }

    public function with(): array
    {
        return [
            'cursos' => Curso::with('maestra')
                ->visiblesPara(auth()->user())
                ->delAnio($this->anio)
                ->ordenados()->get(),
        ];
    }
}; ?>

<div class="space-y-6">
    <flux:heading size="xl">Mis cursos {{ $anio }}</flux:heading>

    @if ($cursos->isEmpty())
        <flux:callout icon="information-circle" heading="No tenés cursos asignados en {{ $anio }}"
                      :text="auth()->user()->esMaestra()
                          ? 'Cada año lectivo tiene sus propios cursos y alumnos. La dirección arma los cursos de '.$anio.' con «Pasar de año» desde el curso anterior, eligiendo qué alumnos pasan y cuáles repiten.'
                          : 'Cada año lectivo tiene sus propios cursos y alumnos. Creá los cursos de '.$anio.' o usá «Pasar de año» en Cursos de la escuela: ahí elegís qué alumnos pasan y cuáles repiten.'" />
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($cursos as $curso)
                <a href="{{ route('cursos.show', $curso) }}" wire:navigate
                   class="rounded-xl border border-zinc-200 p-5 hover:border-zinc-400 dark:border-zinc-700 dark:hover:border-zinc-500">
                    <div class="text-2xl font-semibold">{{ $curso->nombre() }}</div>
                    <div class="text-sm text-zinc-500">Turno {{ $curso->turno->etiqueta() }}</div>
                    @if ($curso->cerrado())
                        <flux:badge size="sm" color="amber" icon="lock-closed" class="mt-2">Año cerrado</flux:badge>
                    @endif
                    @if (! auth()->user()->esMaestra())
                        <div class="mt-2 text-sm">{{ $curso->maestra?->nombre_visible ?? 'Sin maestra' }}</div>
                    @endif
                </a>
            @endforeach
        </div>
    @endif
</div>
