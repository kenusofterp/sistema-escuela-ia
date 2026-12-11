<?php

use App\Models\Alumno;
use App\Models\Curso;
use App\Services\ProcesadorFoto;
use App\Support\Archivos;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    public Curso $curso;

    public ?int $alumnoId = null;

    /** Recorte 4:5 que arma Cropper.js en el navegador. */
    public $foto = null;

    /** La foto entera (achicada a 1600 px en el navegador), para poder reencuadrar después. */
    public $original = null;

    public bool $autorizado = false;

    #[On('abrir-foto')]
    public function abrir(int $alumnoId): void
    {
        $this->authorize('gestionar', $this->curso);
        $alumno = $this->alumno($alumnoId);
        $this->authorize('update', $alumno);

        $this->alumnoId = $alumno->id;
        $this->autorizado = false; // se confirma cada vez que se sube una foto
        $this->foto = null;
        $this->original = null;
        $this->resetValidation();
        $this->modal('foto-alumno')->show();
    }

    /**
     * @param  array  $recorte  encuadre de Cropper.js sobre la original
     */
    public function guardar(ProcesadorFoto $procesador, array $recorte = []): void
    {
        $this->authorize('gestionar', $this->curso);
        $alumno = $this->alumno((int) $this->alumnoId);
        $this->authorize('update', $alumno);

        // Sin original nueva y con una guardada: se está reencuadrando la misma foto.
        $esAjuste = ! $this->original && $alumno->foto_original_path;

        $this->validate([
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'original' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:20480'],
            'autorizado' => $esAjuste ? ['nullable'] : ['accepted'],
        ], [
            'autorizado.accepted' => 'Para guardar la foto tenés que confirmar que la familia la autorizó.',
            'foto.required' => 'Elegí o sacá una foto.',
        ]);

        $procesador->guardar($alumno, $this->foto->get(), auth()->user(), $this->original?->get(), $recorte ?: null);
        $this->foto->delete();
        $this->original?->delete();

        $this->cerrar();
    }

    public function quitarFoto(ProcesadorFoto $procesador): void
    {
        $this->authorize('gestionar', $this->curso);
        $alumno = $this->alumno((int) $this->alumnoId);
        $this->authorize('update', $alumno);
        $procesador->quitar($alumno);
        $this->cerrar();
    }

    private function cerrar(): void
    {
        $this->reset('foto', 'original', 'autorizado', 'alumnoId');
        $this->modal('foto-alumno')->close();
        $this->dispatch('alumnos-actualizados');
    }

    private function alumno(int $id): Alumno
    {
        return $this->curso->inscripciones()->where('alumno_id', $id)->firstOrFail()->alumno;
    }

    public function with(): array
    {
        $alumno = $this->alumnoId ? Alumno::with('autorizoFoto')->find($this->alumnoId) : null;

        return [
            'alumno' => $alumno,
            'fotoActual' => $alumno ? Archivos::foto($alumno) : null,
            'fotoOriginal' => $alumno?->foto_original_path ? Archivos::fotoOriginal($alumno) : null,
        ];
    }
}; ?>

<div>
    <flux:modal name="foto-alumno" class="w-full md:w-[46rem]" @close="$dispatch('foto-cerrada')">
        @if ($alumno)
            <div class="space-y-4" x-data="recorteFoto($wire)" x-on:foto-cerrada.window="limpiar()" wire:key="foto-{{ $alumno->id }}">
                <div>
                    <flux:heading size="lg">Foto de {{ $alumno->apellidoNombre() }}</flux:heading>
                    <flux:text class="mt-1">Se recorta en formato 4:5 (vertical). Arrastrá la foto para moverla y usá la rueda del mouse (o pellizcá en el celular) para acercar o alejar.</flux:text>
                </div>

                <div class="flex flex-wrap gap-2">
                    <label class="cursor-pointer">
                        <span class="inline-flex items-center gap-1.5 rounded-lg bg-zinc-800 px-3 py-2 text-sm font-medium text-white dark:bg-white dark:text-zinc-800">
                            <flux:icon name="camera" variant="micro" /> Sacar foto
                        </span>
                        <input type="file" accept="image/*" capture="environment" class="sr-only" @change="elegir($event)">
                    </label>
                    <label class="cursor-pointer">
                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-300 px-3 py-2 text-sm font-medium dark:border-zinc-600">
                            <flux:icon name="photo" variant="micro" /> Elegir archivo
                        </span>
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="elegir($event)">
                    </label>
                    @if ($fotoOriginal)
                        <flux:button icon="adjustments-horizontal" x-show="!cargada" data-ajustar
                                     data-url="{{ $fotoOriginal }}" data-recorte="{{ json_encode($alumno->foto_recorte) }}"
                                     @click="ajustar($el.dataset.url, JSON.parse($el.dataset.recorte || 'null'))">Ajustar encuadre</flux:button>
                    @endif
                </div>

                <div x-show="cargada" x-cloak class="flex flex-wrap items-center gap-1 rounded-lg border border-zinc-200 p-1 dark:border-zinc-700" data-herramientas>
                    <flux:button size="sm" variant="ghost" icon="magnifying-glass-plus" @click="zoom(0.1)" title="Acercar (agranda la cara)" data-zoom-mas />
                    <flux:button size="sm" variant="ghost" icon="magnifying-glass-minus" @click="zoom(-0.1)" title="Alejar (achica la cara)" data-zoom-menos />
                    <span class="mx-1 h-5 w-px bg-zinc-200 dark:bg-zinc-700"></span>
                    <flux:button size="sm" variant="ghost" icon="arrow-left" @click="mover(-1, 0)" title="Mover a la izquierda" data-mover-izq />
                    <flux:button size="sm" variant="ghost" icon="arrow-right" @click="mover(1, 0)" title="Mover a la derecha" data-mover-der />
                    <flux:button size="sm" variant="ghost" icon="arrow-up" @click="mover(0, -1)" title="Mover hacia arriba" />
                    <flux:button size="sm" variant="ghost" icon="arrow-down" @click="mover(0, 1)" title="Mover hacia abajo" />
                    <span class="mx-1 h-5 w-px bg-zinc-200 dark:bg-zinc-700"></span>
                    <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" @click="girar(-90)" title="Girar a la izquierda" />
                    <flux:button size="sm" variant="ghost" icon="arrow-uturn-right" @click="girar(90)" title="Girar a la derecha" />
                    <flux:button size="sm" variant="ghost" @click="girar(-2)" title="Enderezar un poco a la izquierda">−2°</flux:button>
                    <flux:button size="sm" variant="ghost" @click="girar(2)" title="Enderezar un poco a la derecha">+2°</flux:button>
                    <flux:button size="sm" variant="ghost" icon="arrows-right-left" @click="espejar()" title="Espejar" />
                    <span class="mx-1 h-5 w-px bg-zinc-200 dark:bg-zinc-700"></span>
                    <flux:button size="sm" variant="ghost" icon="arrow-path" @click="restablecer()">Restablecer</flux:button>
                </div>

                <div class="flex gap-3">
                <div class="flex min-h-48 flex-1 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-800" wire:ignore>
                    <img x-ref="imagen" alt="" class="hidden max-h-[50vh] max-w-full">
                    <template x-if="!cargada">
                        <div class="p-6 text-center text-sm text-zinc-500">
                            @if ($fotoActual)
                                <img src="{{ $fotoActual }}" alt="" class="mx-auto mb-2 h-40 rounded">
                                Foto actual
                            @else
                                Todavía no tiene foto.
                            @endif
                        </div>
                    </template>
                </div>
                <div x-show="cargada" x-cloak class="w-24 shrink-0 text-center" wire:ignore>
                    <div x-ref="vista" class="h-[7.5rem] w-24 overflow-hidden rounded-md border border-zinc-300 bg-white shadow-sm dark:border-zinc-600"></div>
                    <flux:text class="mt-1 text-xs">Así queda</flux:text>
                </div>
                </div>
                <template x-if="ajustando">
                    <flux:text class="text-sm">Estás reencuadrando la foto que ya tenía. No hace falta volver a marcar la autorización.</flux:text>
                </template>
                @error('foto') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror

                <div x-show="!ajustando" class="space-y-2">
                <flux:checkbox wire:model="autorizado"
                               label="La madre, el padre o tutor autorizó el uso de esta foto para las portadas"
                               description="Las fotos de los chicos son privadas: solo las ven la maestra y la dirección, y se borran 60 días después de archivar el curso." />
                @error('autorizado') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror
                </div>

                @if ($alumno->autorizacion_foto_at)
                    <flux:text class="text-xs">
                        Última autorización: {{ $alumno->autorizacion_foto_at->format('d/m/Y H:i') }}
                        @if ($alumno->autorizoFoto) por {{ $alumno->autorizoFoto->name }} @endif
                    </flux:text>
                @endif

                <div class="flex items-center justify-between gap-2">
                    <div>
                        @if ($fotoActual)
                            <flux:button variant="ghost" size="sm" icon="trash" wire:click="quitarFoto"
                                         wire:confirm="¿Borrar la foto de {{ $alumno->apellidoNombre() }}?">Quitar foto</flux:button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                        <flux:button variant="primary" @click="subir()" x-bind:disabled="!cargada || subiendo">
                            <span x-text="subiendo ? 'Guardando…' : 'Guardar foto'"></span>
                        </flux:button>
                    </div>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
