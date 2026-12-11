<?php

use App\Actions\GuardarImagen;
use App\Enums\TipoImagen;
use App\Models\Imagen;
use App\Support\Archivos;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    public $archivos = [];
    public string $tipo = 'dibujo';
    public bool $derechos = false;
    public bool $compartida = false;
    public string $filtro = 'todas';

    public function subir(GuardarImagen $guardar): void
    {
        $this->authorize('create', Imagen::class);
        $this->validate([
            'archivos' => ['required', 'array', 'max:20'],
            'archivos.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,svg'],
            'tipo' => ['required', Rule::enum(TipoImagen::class)],
            'derechos' => ['accepted'],
        ], ['derechos.accepted' => 'Tenés que confirmar que tenés derecho a usar estas imágenes.']);

        $compartida = $this->compartida && auth()->user()->esDirectivo();
        foreach ($this->archivos as $archivo) {
            $guardar($archivo, auth()->user(), TipoImagen::from($this->tipo), $compartida);
        }

        $this->reset('archivos', 'derechos');
        session()->flash('ok', 'Imágenes subidas.');
    }

    public function borrar(Imagen $imagen): void
    {
        $this->authorize('delete', $imagen);
        Storage::disk('local')->delete($imagen->path);
        $imagen->delete();
    }

    public function with(): array
    {
        $q = Imagen::disponiblesPara(auth()->user())->latest();
        match ($this->filtro) {
            'mias' => $q->where('user_id', auth()->id()),
            'escuela' => $q->whereNotNull('escuela_id')->whereNull('user_id'),
            'sistema' => $q->whereNull('escuela_id'),
            default => null,
        };

        return ['imagenes' => $q->get()];
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Biblioteca de imágenes</flux:heading>
        <flux:subheading>Fondos, dibujos y fotos para reutilizar en tus diseños.</flux:subheading>
    </div>

    @if (session('ok'))
        <flux:callout variant="success" icon="check-circle" :heading="session('ok')" />
    @endif

    <form wire:submit="subir" class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <div class="flex flex-wrap items-end gap-3">
            <input type="file" wire:model="archivos" multiple accept=".jpg,.jpeg,.png,.webp,.svg" class="text-sm">
            <flux:select wire:model="tipo" size="sm" class="w-36" label="Tipo">
                @foreach (\App\Enums\TipoImagen::cases() as $t)
                    <flux:select.option :value="$t->value">{{ $t->etiqueta() }}</flux:select.option>
                @endforeach
            </flux:select>
            @if (auth()->user()->esDirectivo())
                <flux:checkbox wire:model="compartida" label="Compartir con toda la escuela" />
            @endif
            <flux:button type="submit" variant="primary" size="sm">Subir</flux:button>
            <span wire:loading wire:target="archivos" class="text-sm">Cargando archivos…</span>
        </div>
        <flux:checkbox wire:model="derechos"
                       label="Tengo derecho a usar estas imágenes. No subo personajes ni marcas con licencia (Disney, Marvel, Barbie, escudos de clubes, etc.) sin autorización." />
        @error('derechos') <flux:text class="text-sm text-red-600">{{ $message }}</flux:text> @enderror
        @error('archivos.*') <flux:text class="text-sm text-red-600">{{ $message }}</flux:text> @enderror
    </form>

    <div class="flex gap-2">
        @foreach (['todas' => 'Todas', 'mias' => 'Mías', 'escuela' => 'De la escuela', 'sistema' => 'Del sistema'] as $valor => $etq)
            <flux:button size="sm" :variant="$filtro === $valor ? 'primary' : 'ghost'" wire:click="$set('filtro', '{{ $valor }}')">{{ $etq }}</flux:button>
        @endforeach
    </div>

    <div class="grid grid-cols-2 gap-4 sm:grid-cols-4 lg:grid-cols-6">
        @forelse ($imagenes as $img)
            <div class="group relative rounded-lg border border-zinc-200 p-2 dark:border-zinc-700" wire:key="img-{{ $img->id }}">
                <div class="flex aspect-square items-center justify-center overflow-hidden rounded bg-[repeating-conic-gradient(#f4f4f5_0_25%,#fff_0_50%)] bg-[length:12px_12px]">
                    <img src="{{ Archivos::imagen($img) }}" alt="" class="max-h-full max-w-full object-contain" loading="lazy">
                </div>
                <div class="mt-1 truncate text-xs">{{ $img->nombre }}</div>
                <div class="text-xs text-zinc-500">{{ $img->tipo->etiqueta() }} · {{ $img->escuela_id === null ? 'sistema' : ($img->user_id === null ? 'escuela' : 'mía') }}</div>
                @can('delete', $img)
                    <button class="absolute right-1 top-1 hidden rounded bg-white/90 px-1.5 text-red-600 shadow group-hover:block"
                            wire:click="borrar({{ $img->id }})" wire:confirm="¿Borrar {{ $img->nombre }}? Los diseños que la usan la van a mostrar vacía.">✕</button>
                @endcan
            </div>
        @empty
            <flux:text>No hay imágenes todavía.</flux:text>
        @endforelse
    </div>
</div>
