<?php

use App\Models\Curso;
use App\Models\Division;
use App\Models\Grado;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

/**
 * El administrador del sistema carga las listas de grados (Jardín, 1°…) y de
 * divisiones (A, B, Roja…) que se eligen al crear un curso en cualquier escuela.
 */
new class extends Component {
    // Grado en edición (null = nuevo)
    public ?int $gradoId = null;
    public string $gradoNombre = '';
    public int|string $gradoOrden = '';

    // División en edición (null = nueva)
    public ?int $divisionId = null;
    public string $divisionNombre = '';
    public int|string $divisionOrden = '';

    /* --------------------------------------------------------- grados */

    public function nuevoGrado(): void
    {
        $this->reset('gradoId', 'gradoNombre');
        $this->gradoOrden = (Grado::max('orden') ?? 0) + 1;
        $this->resetValidation();
        $this->modal('grado')->show();
    }

    public function editarGrado(Grado $grado): void
    {
        $this->gradoId = $grado->id;
        $this->gradoNombre = $grado->nombre;
        $this->gradoOrden = $grado->orden;
        $this->resetValidation();
        $this->modal('grado')->show();
    }

    public function guardarGrado(): void
    {
        $datos = $this->validate([
            'gradoNombre' => ['required', 'string', 'max:30', Rule::unique('grados', 'nombre')->ignore($this->gradoId)],
            'gradoOrden' => ['required', 'integer', 'between:-100,100'],
        ], [], ['gradoNombre' => 'nombre', 'gradoOrden' => 'orden']);

        Grado::updateOrCreate(['id' => $this->gradoId], ['nombre' => trim($datos['gradoNombre']), 'orden' => $datos['gradoOrden']]);
        $this->modal('grado')->close();
    }

    public function borrarGrado(Grado $grado): void
    {
        $usados = Curso::withoutGlobalScopes()->where('grado_id', $grado->id)->count();
        if ($usados > 0) {
            $this->addError('grados', "No se puede borrar {$grado->nombre}: lo usan {$usados} curso(s). Podés cambiarle el nombre.");

            return;
        }
        $grado->delete();
    }

    /* ----------------------------------------------------- divisiones */

    public function nuevaDivision(): void
    {
        $this->reset('divisionId', 'divisionNombre');
        $this->divisionOrden = (Division::max('orden') ?? 0) + 1;
        $this->resetValidation();
        $this->modal('division')->show();
    }

    public function editarDivision(Division $division): void
    {
        $this->divisionId = $division->id;
        $this->divisionNombre = $division->nombre;
        $this->divisionOrden = $division->orden;
        $this->resetValidation();
        $this->modal('division')->show();
    }

    /**
     * Al cambiarle el nombre a una división también se renombra en los cursos
     * que la usan (si en algún caso eso repitiera un curso, no se cambia nada).
     */
    public function guardarDivision(): void
    {
        $datos = $this->validate([
            'divisionNombre' => ['required', 'string', 'max:10', Rule::unique('divisiones', 'nombre')->ignore($this->divisionId)],
            'divisionOrden' => ['required', 'integer', 'between:-100,100'],
        ], [], ['divisionNombre' => 'nombre', 'divisionOrden' => 'orden']);
        $nombre = trim($datos['divisionNombre']);

        $division = $this->divisionId ? Division::findOrFail($this->divisionId) : new Division;
        $anterior = $division->nombre;

        try {
            DB::transaction(function () use ($division, $nombre, $datos, $anterior) {
                $division->fill(['nombre' => $nombre, 'orden' => $datos['divisionOrden']])->save();
                if ($anterior !== null && $anterior !== $nombre) {
                    Curso::withoutGlobalScopes()->where('division', $anterior)->update(['division' => $nombre]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            $this->addError('divisionNombre', "Hay cursos con {$anterior} y con {$nombre} en el mismo grado, año y turno: no se puede renombrar.");

            return;
        }

        $this->modal('division')->close();
    }

    /** Los cursos que ya la usan la conservan; solo deja de aparecer para cursos nuevos. */
    public function borrarDivision(Division $division): void
    {
        $division->delete();
    }

    public function with(): array
    {
        return [
            'grados' => Grado::withCount(['cursos' => fn ($q) => $q->withoutGlobalScopes()])->ordenados()->get(),
            'divisiones' => Division::ordenadas()->get(),
            'usoDivisiones' => Curso::withoutGlobalScopes()->selectRaw('division, count(*) as total')->groupBy('division')->pluck('total', 'division'),
        ];
    }
}; ?>

<div class="space-y-8">
    <div>
        <flux:heading size="xl">Grados y divisiones</flux:heading>
        <flux:text class="mt-1">Son las opciones que aparecen al crear un curso, en todas las escuelas. El orden define cómo se listan los cursos y a qué grado pasan al cambiar de año.</flux:text>
    </div>

    <div class="grid gap-8 lg:grid-cols-2">
        {{-- Grados --}}
        <section class="space-y-3">
            <div class="flex items-center justify-between">
                <flux:heading size="lg">Grados</flux:heading>
                <flux:button size="sm" variant="primary" icon="plus" wire:click="nuevoGrado">Nuevo grado</flux:button>
            </div>
            @error('grados') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" /> @enderror
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Orden</flux:table.column>
                    <flux:table.column>Nombre</flux:table.column>
                    <flux:table.column>Cursos</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($grados as $g)
                        <flux:table.row :key="'g'.$g->id">
                            <flux:table.cell>{{ $g->orden }}</flux:table.cell>
                            <flux:table.cell class="font-medium">{{ $g->nombre }}</flux:table.cell>
                            <flux:table.cell>{{ $g->cursos_count }}</flux:table.cell>
                            <flux:table.cell class="text-right">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editarGrado({{ $g->id }})" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="borrarGrado({{ $g->id }})"
                                             wire:confirm="¿Borrar el grado {{ $g->nombre }}?" />
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="4">No hay grados cargados.</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </section>

        {{-- Divisiones --}}
        <section class="space-y-3">
            <div class="flex items-center justify-between">
                <flux:heading size="lg">Divisiones</flux:heading>
                <flux:button size="sm" variant="primary" icon="plus" wire:click="nuevaDivision">Nueva división</flux:button>
            </div>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Orden</flux:table.column>
                    <flux:table.column>Nombre</flux:table.column>
                    <flux:table.column>Cursos</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($divisiones as $d)
                        <flux:table.row :key="'d'.$d->id">
                            <flux:table.cell>{{ $d->orden }}</flux:table.cell>
                            <flux:table.cell class="font-medium">{{ $d->nombre }}</flux:table.cell>
                            <flux:table.cell>{{ $usoDivisiones[$d->nombre] ?? 0 }}</flux:table.cell>
                            <flux:table.cell class="text-right">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editarDivision({{ $d->id }})" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="borrarDivision({{ $d->id }})"
                                             wire:confirm="¿Quitar la división {{ $d->nombre }} de la lista? Los cursos que ya la tienen la conservan." />
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="4">No hay divisiones cargadas.</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </section>
    </div>

    <flux:modal name="grado" class="md:w-96">
        <form wire:submit="guardarGrado" class="space-y-4">
            <flux:heading size="lg">{{ $gradoId ? 'Editar grado' : 'Nuevo grado' }}</flux:heading>
            <flux:input wire:model="gradoNombre" label="Nombre" placeholder="Sala de 5" maxlength="30" required />
            <flux:input type="number" wire:model="gradoOrden" label="Orden" description="Menor primero. Al pasar de año, el curso va al grado que sigue en este orden." required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="division" class="md:w-96">
        <form wire:submit="guardarDivision" class="space-y-4">
            <flux:heading size="lg">{{ $divisionId ? 'Editar división' : 'Nueva división' }}</flux:heading>
            <flux:input wire:model="divisionNombre" label="Nombre" placeholder="A" maxlength="10" required />
            <flux:input type="number" wire:model="divisionOrden" label="Orden" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
