@props(['grados', 'divisiones'])

{{-- Desplegables de grado y división: las listas las carga el administrador en "Grados y divisiones". --}}
<flux:select wire:model="grado_id" label="Grado" placeholder="Elegí…">
    @foreach ($grados as $g)
        <flux:select.option :value="$g->id">{{ $g->nombre }}</flux:select.option>
    @endforeach
</flux:select>
<flux:select wire:model="division" label="División" placeholder="Elegí…">
    @foreach ($divisiones as $d)
        <flux:select.option :value="$d">{{ $d }}</flux:select.option>
    @endforeach
</flux:select>
