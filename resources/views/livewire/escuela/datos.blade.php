<?php

use App\Actions\GuardarLogoEscuela;
use App\Support\Archivos;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    public string $nombre = '';
    public string $nombre_corto = '';
    public string $localidad = '';
    public $logo = null;

    public function mount(): void
    {
        $escuela = auth()->user()->escuela;
        $this->authorize('update', $escuela);

        $this->fill($escuela->only('nombre', 'nombre_corto', 'localidad'));
    }

    public function guardar(): void
    {
        $escuela = auth()->user()->escuela;
        $this->authorize('update', $escuela);

        $escuela->update($this->validate([
            'nombre' => ['required', 'string', 'max:160'],
            'nombre_corto' => ['nullable', 'string', 'max:60'],
            'localidad' => ['nullable', 'string', 'max:120'],
        ]));

        $this->dispatch('escuela-guardada');
    }

    public function updatedLogo(GuardarLogoEscuela $guardar): void
    {
        $escuela = auth()->user()->escuela;
        $this->authorize('update', $escuela);

        $this->validate([
            'logo' => ['required', 'file', 'max:3072', 'mimes:png,svg', 'mimetypes:image/png,image/svg+xml,image/svg,text/xml,text/plain'],
        ], ['logo.mimes' => 'El logo tiene que ser PNG o SVG.']);

        $guardar($escuela, $this->logo);
        $this->logo = null;
        $this->dispatch('logo-guardado');
    }

    public function with(): array
    {
        return ['urlLogo' => Archivos::logo(auth()->user()->escuela->refresh())];
    }
}; ?>

<div class="max-w-xl space-y-8">
    <div>
        <flux:heading size="xl">Datos de la escuela</flux:heading>
        <flux:subheading>Se imprimen en todas las portadas. Las maestras no los tipean.</flux:subheading>
    </div>

    <form wire:submit="guardar" class="space-y-4">
        <flux:input wire:model="nombre" label="Nombre completo" required />
        <flux:input wire:model="nombre_corto" label="Nombre corto" />
        <flux:input wire:model="localidad" label="Localidad" />

        <div class="flex items-center gap-4">
            <flux:button type="submit" variant="primary">Guardar</flux:button>
            <x-action-message on="escuela-guardada">Guardado.</x-action-message>
        </div>
    </form>

    <div class="space-y-3">
        <flux:heading>Logo</flux:heading>
        <div class="flex items-center gap-4">
            <div class="flex size-28 items-center justify-center rounded-lg border border-dashed border-zinc-300 bg-[repeating-conic-gradient(#f4f4f5_0_25%,#fff_0_50%)] bg-[length:16px_16px] p-2 dark:border-zinc-600">
                @if ($urlLogo)
                    <img src="{{ $urlLogo }}" alt="Logo" class="max-h-full max-w-full object-contain">
                @else
                    <flux:icon name="photo" class="text-zinc-400" />
                @endif
            </div>
            <div class="space-y-1">
                <input type="file" wire:model="logo" accept=".png,.svg,image/png,image/svg+xml" class="text-sm">
                <flux:text class="text-xs">PNG o SVG, fondo transparente recomendado. Máx. 3 MB.</flux:text>
                <div wire:loading wire:target="logo" class="text-xs">Subiendo…</div>
                <x-action-message on="logo-guardado">Logo actualizado.</x-action-message>
                @error('logo') <flux:text class="text-sm text-red-600">{{ $message }}</flux:text> @enderror
            </div>
        </div>
    </div>
</div>
