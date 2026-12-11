<?php

use App\Models\Curso;
use App\Support\AnioLectivo;
use Livewire\Volt\Component;

new class extends Component {
    public int $anio;

    /** Año del curso que se está mirando, si la página es de un curso. */
    public ?int $anioDelCurso = null;

    public function mount(): void
    {
        $this->anio = AnioLectivo::actual();
        $curso = request()->route('curso');
        $this->anioDelCurso = $curso instanceof Curso ? $curso->anio_lectivo : null;
    }

    public function updatedAnio(int $anio): void
    {
        abort_unless(in_array($anio, AnioLectivo::opciones(), true), 422);
        AnioLectivo::elegir($anio);
        $this->dispatch('anio-cambiado', anio: $anio);

        // Cada curso es de un solo año: si se elige otro, se vuelve a la lista de cursos de ese año.
        if ($this->anioDelCurso !== null && $this->anioDelCurso !== $anio) {
            $this->redirectRoute('cursos.index', navigate: true);
        }
    }
}; ?>

<div>
    <flux:select wire:model.live="anio" size="sm" label="Año lectivo">
        @foreach (\App\Support\AnioLectivo::opciones() as $a)
            <flux:select.option :value="$a">{{ $a }}</flux:select.option>
        @endforeach
    </flux:select>
</div>
