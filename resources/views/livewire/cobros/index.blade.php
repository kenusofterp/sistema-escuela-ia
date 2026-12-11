<?php

use App\Models\Curso;
use App\Services\EstadoCuentaCurso;
use App\Support\AnioLectivo;
use App\Support\Dinero;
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
        $cursos = Curso::with('maestra')
            ->visiblesPara(auth()->user())
            ->delAnio($this->anio)
            ->ordenados()->get();

        return [
            'cursos' => $cursos,
            'estados' => $cursos->mapWithKeys(fn (Curso $c) => [$c->id => (new EstadoCuentaCurso($c))->totales]),
        ];
    }
}; ?>

<div class="space-y-6">
    <flux:heading size="xl">Cobros y gastos {{ $anio }}</flux:heading>

    @if ($cursos->isEmpty())
        <flux:callout icon="information-circle" heading="No hay cursos en {{ $anio }}" />
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($cursos as $curso)
                @php($t = $estados[$curso->id])
                <a href="{{ route('cursos.cobros', $curso) }}" wire:navigate wire:key="c-{{ $curso->id }}"
                   class="rounded-xl border border-zinc-200 p-5 hover:border-zinc-400 dark:border-zinc-700 dark:hover:border-zinc-500">
                    <div class="flex items-baseline justify-between">
                        <div class="text-2xl font-semibold">{{ $curso->nombre() }}</div>
                        <div class="text-sm text-zinc-500">{{ $curso->turno->etiqueta() }}</div>
                    </div>
                    @if (! auth()->user()->esMaestra())
                        <div class="text-sm">{{ $curso->maestra?->nombre_visible ?? 'Sin maestra' }}</div>
                    @endif
                    <dl class="mt-3 grid grid-cols-2 gap-y-1 text-sm">
                        <dt class="text-zinc-500">En caja</dt><dd class="text-right font-medium">{{ Dinero::formato($t['caja']) }}</dd>
                        <dt class="text-zinc-500">Deuda vencida</dt>
                        <dd @class(['text-right font-medium', 'text-red-600' => $t['vencido'] > 0])>{{ Dinero::formato($t['vencido']) }}</dd>
                    </dl>
                    <div class="mt-2 text-xs {{ $t['morosos'] ? 'text-red-600' : 'text-zinc-500' }}">
                        {{ $t['morosos'] ? $t['morosos'].' '.($t['morosos'] === 1 ? 'alumno' : 'alumnos').' con deuda vencida' : 'Nadie con deuda vencida' }}
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
