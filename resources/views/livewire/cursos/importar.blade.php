<?php

use App\Actions\ImportarAlumnos;
use App\Actions\ImportarFotosZip;
use App\Models\Curso;
use App\Services\ProcesadorFoto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    public Curso $curso;

    // --- Alumnos desde planilla ---
    public $planilla = null;

    /** Vista previa: la arma el servidor, el navegador no la puede tocar. */
    #[Locked]
    public array $filas = [];

    // --- Fotos desde ZIP ---
    public $zip = null;

    public bool $autorizadoLote = false;

    #[Locked]
    public ?array $resultadoZip = null;

    /** archivo sin match (índice) => alumno elegido a mano */
    public array $asignar = [];

    public function mount(Curso $curso): void
    {
        $this->authorize('gestionar', $curso);
        $this->curso = $curso->load('maestra');
    }

    /* ---------------- planilla ---------------- */

    public function previsualizar(ImportarAlumnos $importar): void
    {
        $this->authorize('gestionar', $this->curso);
        $this->validate(['planilla' => ['required', 'file', 'max:5120', 'extensions:xlsx,ods,csv,txt']],
            ['planilla.extensions' => 'Usá un archivo .xlsx, .ods o .csv.']);

        try {
            $this->filas = $importar->vistaPrevia($this->curso, $this->planilla->getRealPath(), $this->planilla->getClientOriginalExtension());
        } catch (ValidationException $e) {
            $this->filas = [];
            $this->addError('planilla', collect($e->errors())->flatten()->first());
        }
    }

    public function confirmar(ImportarAlumnos $importar): void
    {
        $this->authorize('gestionar', $this->curso);
        $n = $importar->confirmar($this->curso, $this->filas);
        $this->reset('filas', 'planilla');
        session()->flash('ok', $n === 1 ? 'Se inscribió 1 alumno.' : "Se inscribieron {$n} alumnos.");
        $this->redirectRoute('cursos.show', $this->curso, navigate: true);
    }

    public function cancelarPlanilla(): void
    {
        $this->reset('filas', 'planilla');
    }

    public function plantilla()
    {
        return response()->streamDownload(function () {
            echo "\u{FEFF}apellido;nombre;sexo;nombre en grilla\r\nPérez;Juan Martín;V;Juanma\r\nGómez;Sofía;M;\r\n";
        }, 'alumnos.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ---------------- fotos en lote ---------------- */

    public function importarZip(ImportarFotosZip $importar): void
    {
        $this->authorize('gestionar', $this->curso);
        $this->validate([
            'zip' => ['required', 'file', 'max:102400', 'extensions:zip'],
            'autorizadoLote' => ['accepted'],
        ], [
            'autorizadoLote.accepted' => 'Confirmá que las familias autorizaron el uso de estas fotos.',
            'zip.extensions' => 'Tiene que ser un archivo .zip.',
        ]);

        $this->descartarSinMatch();
        try {
            $this->resultadoZip = $importar($this->curso, $this->zip->getRealPath(), auth()->user());
        } catch (ValidationException $e) {
            $this->addError('zip', collect($e->errors())->flatten()->first());

            return;
        }
        $this->zip->delete();
        $this->reset('zip', 'asignar');
    }

    public function asignarFoto(int $indice, ProcesadorFoto $procesador): void
    {
        $this->authorize('gestionar', $this->curso);
        $item = $this->resultadoZip['sin_match'][$indice] ?? null;
        $alumnoId = (int) ($this->asignar[$indice] ?? 0);
        if (! $item || ! $alumnoId) {
            return;
        }
        $this->validarTemporal($item['path']);
        $alumno = $this->curso->inscripciones()->where('alumno_id', $alumnoId)->firstOrFail()->alumno;
        $this->authorize('update', $alumno);

        try {
            $procesador->guardarDesdeOriginal($alumno, Storage::disk('local')->get($item['path']), auth()->user());
        } catch (ValidationException $e) {
            $this->addError("asignar.{$indice}", collect($e->errors())->flatten()->first());

            return;
        }
        Storage::disk('local')->delete($item['path']);

        $r = $this->resultadoZip;
        $r['asignadas'][] = ['alumno_id' => $alumno->id, 'alumno' => $alumno->apellidoNombre(), 'archivo' => $item['archivo']];
        unset($r['sin_match'][$indice]);
        $this->resultadoZip = $r;
        unset($this->asignar[$indice]);
    }

    public function terminarZip(): void
    {
        $this->descartarSinMatch();
        $this->reset('resultadoZip', 'asignar', 'autorizadoLote');
    }

    private function descartarSinMatch(): void
    {
        foreach ($this->resultadoZip['sin_match'] ?? [] as $item) {
            $this->validarTemporal($item['path']);
            Storage::disk('local')->delete($item['path']);
        }
    }

    /** Defensa en profundidad: solo se tocan archivos de la carpeta temporal de este curso. */
    private function validarTemporal(string $path): void
    {
        abort_unless(Str::startsWith($path, ImportarFotosZip::carpetaTemporal($this->curso).'/') && ! Str::contains($path, '..'), 403);
    }

    public function with(): array
    {
        $miniaturas = [];
        foreach ($this->resultadoZip['sin_match'] ?? [] as $i => $item) {
            try {
                $img = (new ImageManager(new Driver))->decodeBinary(Storage::disk('local')->get($item['path']))->coverDown(96, 120);
                $miniaturas[$i] = $img->encode(new JpegEncoder(70, strip: true))->toDataUri()->toString();
            } catch (\Throwable) {
                $miniaturas[$i] = null;
            }
        }

        return [
            'miniaturas' => $miniaturas,
            'inscriptos' => $this->resultadoZip ? $this->curso->inscriptosOrdenados() : collect(),
            'resumen' => collect($this->filas)->countBy('estado'),
        ];
    }
}; ?>

<div>
    <x-curso-nav :curso="$curso" />

    <div class="grid gap-10 xl:grid-cols-2">
        {{-- ============ Alumnos desde Excel / CSV ============ --}}
        <section class="space-y-4">
            <div>
                <flux:heading size="lg">Alumnos desde Excel o CSV</flux:heading>
                <flux:text class="mt-1">
                    Columnas: <strong>apellido</strong>, <strong>nombre</strong>, <strong>sexo</strong> (V o M) y, si querés,
                    <strong>nombre en grilla</strong>. Primero vas a ver una vista previa; nada se guarda hasta que confirmes.
                    <button type="button" class="underline" wire:click="plantilla">Bajar planilla de ejemplo</button>
                </flux:text>
            </div>

            @if (! $filas)
                <form wire:submit="previsualizar" class="flex flex-wrap items-end gap-3">
                    <flux:input type="file" wire:model="planilla" accept=".xlsx,.ods,.csv" label="Archivo" class="max-w-sm" />
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="planilla,previsualizar">Ver vista previa</flux:button>
                </form>
                @error('planilla') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" /> @enderror
            @else
                <div class="flex flex-wrap gap-2 text-sm">
                    <flux:badge color="green">{{ ($resumen['nuevo'] ?? 0) + ($resumen['existente'] ?? 0) }} para inscribir</flux:badge>
                    @if ($resumen['ya_inscripto'] ?? 0) <flux:badge color="zinc">{{ $resumen['ya_inscripto'] }} ya estaban</flux:badge> @endif
                    @if ($resumen['error'] ?? 0) <flux:badge color="red">{{ $resumen['error'] }} con errores (no se importan)</flux:badge> @endif
                </div>

                <div class="max-h-[28rem] overflow-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-zinc-50 text-left text-xs text-zinc-500 dark:bg-zinc-800">
                            <tr><th class="px-2 py-1.5">Fila</th><th class="px-2">Apellido</th><th class="px-2">Nombre</th><th class="px-2">Sexo</th><th class="px-2">Estado</th></tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                            @foreach ($filas as $f)
                                <tr @class(['bg-red-50 dark:bg-red-950/40' => $f['estado'] === 'error'])>
                                    <td class="px-2 py-1 text-zinc-500">{{ $f['fila'] }}</td>
                                    <td class="px-2">{{ $f['apellido'] }}</td>
                                    <td class="px-2">{{ $f['nombre'] }}</td>
                                    <td class="px-2">{{ $f['sexo'] ? \App\Enums\Sexo::from($f['sexo'])->etiqueta() : '—' }}</td>
                                    <td class="px-2 text-xs">
                                        @if ($f['estado'] === 'error')
                                            <span class="text-red-700 dark:text-red-400">{{ $f['mensaje'] }}</span>
                                        @elseif ($f['mensaje'])
                                            <span class="text-zinc-500">{{ $f['mensaje'] }}</span>
                                        @else
                                            <span class="text-green-700 dark:text-green-400">Nuevo</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex gap-2">
                    <flux:button variant="primary" wire:click="confirmar"
                                 :disabled="(($resumen['nuevo'] ?? 0) + ($resumen['existente'] ?? 0)) === 0">
                        Confirmar e inscribir
                    </flux:button>
                    <flux:button variant="ghost" wire:click="cancelarPlanilla">Elegir otro archivo</flux:button>
                </div>
            @endif
        </section>

        {{-- ============ Fotos en lote (ZIP) ============ --}}
        <section class="space-y-4">
            <div>
                <flux:heading size="lg">Fotos en lote (ZIP)</flux:heading>
                <flux:text class="mt-1">
                    Un ZIP con una foto por alumno llamada <strong>apellido_nombre.jpg</strong> (por ejemplo <code>perez_juan_martin.jpg</code>;
                    no importan tildes, mayúsculas ni el orden). Se recortan solas al centro en formato 4:5.
                </flux:text>
            </div>

            @if (! $resultadoZip)
                <form wire:submit="importarZip" class="space-y-3">
                    <flux:input type="file" wire:model="zip" accept=".zip" label="Archivo ZIP" class="max-w-sm" />
                    @error('zip') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror
                    <flux:checkbox wire:model="autorizadoLote" label="Las familias de todos estos alumnos autorizaron el uso de sus fotos para las portadas" />
                    @error('autorizadoLote') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="zip,importarZip">
                        <span wire:loading.remove wire:target="importarZip">Subir fotos</span>
                        <span wire:loading wire:target="importarZip">Procesando…</span>
                    </flux:button>
                </form>
            @else
                <flux:callout variant="success" icon="check-circle"
                              :heading="count($resultadoZip['asignadas']).' fotos asignadas'" />

                @if ($resultadoZip['errores'])
                    <flux:callout variant="warning" icon="exclamation-triangle" heading="Algunos archivos no se pudieron usar">
                        <ul class="list-inside list-disc text-sm">
                            @foreach ($resultadoZip['errores'] as $e) <li>{{ $e }}</li> @endforeach
                        </ul>
                    </flux:callout>
                @endif

                @if ($resultadoZip['sin_match'])
                    <div>
                        <flux:heading>Sin coincidencia: elegí a quién corresponde cada una</flux:heading>
                        <ul class="mt-2 divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                            @foreach ($resultadoZip['sin_match'] as $i => $item)
                                <li class="flex items-center gap-3 px-3 py-2" wire:key="sm-{{ $i }}">
                                    @if ($miniaturas[$i] ?? null)
                                        <img src="{{ $miniaturas[$i] }}" alt="" class="h-15 w-12 rounded object-cover">
                                    @endif
                                    <div class="min-w-0 flex-1 truncate text-sm">{{ $item['archivo'] }}</div>
                                    <select wire:model="asignar.{{ $i }}" class="max-w-48 rounded border-zinc-300 bg-transparent py-1 text-sm dark:border-zinc-600">
                                        <option value="">Elegir alumno…</option>
                                        @foreach ($inscriptos as $ins)
                                            <option value="{{ $ins->alumno_id }}">{{ $ins->alumno->apellidoNombre() }}{{ $ins->alumno->foto_path ? ' (ya tiene)' : '' }}</option>
                                        @endforeach
                                    </select>
                                    <flux:button size="sm" wire:click="asignarFoto({{ $i }})">Asignar</flux:button>
                                </li>
                                @error("asignar.$i") <li class="px-3 pb-2 text-sm text-red-600">{{ $message }}</li> @enderror
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="flex gap-2">
                    <flux:button variant="primary" :href="route('cursos.show', $curso)" wire:navigate>Ver alumnos</flux:button>
                    @if ($resultadoZip['sin_match'])
                        <flux:button variant="ghost" wire:click="terminarZip" wire:confirm="Las fotos sin asignar se descartan. ¿Seguir?">Subir otro ZIP</flux:button>
                    @else
                        <flux:button variant="ghost" wire:click="terminarZip">Subir otro ZIP</flux:button>
                    @endif
                </div>
            @endif
        </section>
    </div>
</div>
