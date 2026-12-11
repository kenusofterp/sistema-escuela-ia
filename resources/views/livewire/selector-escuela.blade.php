<?php

use Livewire\Volt\Component;

new class extends Component {
    public int $escuela;

    public function mount(): void
    {
        $this->escuela = (int) auth()->user()->escuela_id;
    }

    public function updatedEscuela(int $id): void
    {
        abort_unless(auth()->user()->cambiarEscuela($id), 403);
        $this->redirectRoute('dashboard', navigate: false);
    }

    public function with(): array
    {
        return ['escuelas' => auth()->user()->escuelasDisponibles()->get()];
    }
}; ?>

<div>
    @if ($escuelas->count() > 1)
        <flux:select wire:model.live="escuela" size="sm" label="Escuela">
            @foreach ($escuelas as $e)
                <flux:select.option :value="$e->id">{{ $e->nombre_corto ?: $e->nombre }} · {{ $e->pivot->rol === 'directivo' ? 'Directivo' : 'Maestra' }}</flux:select.option>
            @endforeach
        </flux:select>
    @endif
</div>
