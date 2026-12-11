<?php

use App\Actions\GuardarCurso;
use App\Enums\Turno;
use App\Models\Curso;
use App\Models\Division;
use App\Models\Grado;
use App\Support\AnioLectivo;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component {
    public int $anio;

    public ?int $editandoId = null;
    public int|string|null $grado_id = ''; // '' (no null) para que el select muestre "Elegí…" y no Jardín, que es la primera opción
    public string $division = '';
    public string $turno = 'manana';
    public int|string|null $user_id = null;

    public function mount(): void
    {
        $this->authorize('create', Curso::class);
        $this->anio = AnioLectivo::actual();
    }

    #[On('anio-cambiado')]
    public function cambiarAnio(int $anio): void
    {
        $this->anio = $anio;
    }

    public function nuevo(): void
    {
        $this->reset('editandoId', 'grado_id', 'division', 'turno', 'user_id');
        $this->resetValidation();
        $this->modal('curso')->show();
    }

    public function editar(Curso $curso): void
    {
        $this->authorize('update', $curso);
        $this->editandoId = $curso->id;
        $this->grado_id = $curso->grado_id;
        $this->division = $curso->division;
        $this->turno = $curso->turno->value;
        $this->user_id = $curso->user_id;
        $this->resetValidation();
        $this->modal('curso')->show();
    }

    public function guardar(GuardarCurso $guardar): void
    {
        $this->resetErrorBag();
        $curso = $this->editandoId ? Curso::findOrFail($this->editandoId) : null;
        $this->authorize($curso ? 'update' : 'create', $curso ?? Curso::class);

        $guardar(auth()->user()->escuela, $this->anio, $this->only('grado_id', 'division', 'turno', 'user_id'), $curso);

        $this->modal('curso')->close();
    }

    public function borrar(Curso $curso): void
    {
        $this->authorize('delete', $curso);
        $curso->delete();
    }

    public function with(): array
    {
        return [
            'cursos' => Curso::with('maestra')->delAnio($this->anio)
                ->ordenados()->get(),
            'maestras' => auth()->user()->escuela->maestras()->wherePivot('activo', true)->where('users.activo', true)->orderBy('name')->get(),
            'turnos' => Turno::cases(),
            'grados' => Grado::ordenados()->get(),
            'divisiones' => Division::opciones($this->division),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center justify-between">
        <flux:heading size="xl">Cursos {{ $anio }}</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="nuevo">Nuevo curso</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Curso</flux:table.column>
            <flux:table.column>Turno</flux:table.column>
            <flux:table.column>Maestra</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($cursos as $curso)
                <flux:table.row :key="$curso->id">
                    <flux:table.cell class="font-medium">
                        <a href="{{ route('cursos.show', $curso) }}" wire:navigate class="hover:underline">{{ $curso->nombre() }}</a>
                        @if ($curso->archivado())
                            <flux:badge size="sm" color="zinc" class="ml-1">Archivado {{ $curso->archivado_at->format('d/m/Y') }}</flux:badge>
                        @elseif ($curso->cerrado())
                            <flux:badge size="sm" color="amber" icon="lock-closed" class="ml-1">Año cerrado</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $curso->turno->etiqueta() }}</flux:table.cell>
                    <flux:table.cell>{{ $curso->maestra?->nombre_visible ?? $curso->maestra?->name ?? '— sin asignar —' }}</flux:table.cell>
                    <flux:table.cell class="text-right">
                        <flux:button size="sm" variant="ghost" icon="forward" :href="route('cursos.promover', $curso)" wire:navigate>Pasar de año</flux:button>
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editar({{ $curso->id }})" />
                        @can('delete', $curso)
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="borrar({{ $curso->id }})"
                                     wire:confirm="¿Borrar el curso {{ $curso->nombre() }}?" />
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="4">No hay cursos cargados para {{ $anio }}.</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="curso" class="md:w-96">
        <form wire:submit="guardar" class="space-y-4">
            <flux:heading size="lg">{{ $editandoId ? 'Editar curso' : 'Nuevo curso '.$anio }}</flux:heading>

            <div class="grid grid-cols-2 gap-3">
                <x-campos-grado-division :grados="$grados" :divisiones="$divisiones" />
            </div>

            <flux:select wire:model="turno" label="Turno">
                @foreach ($turnos as $t)
                    <flux:select.option :value="$t->value">{{ $t->etiqueta() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="user_id" label="Maestra a cargo">
                <flux:select.option value="">— sin asignar —</flux:select.option>
                @foreach ($maestras as $m)
                    <flux:select.option :value="$m->id">{{ $m->name }} ({{ $m->nombre_visible }})</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
