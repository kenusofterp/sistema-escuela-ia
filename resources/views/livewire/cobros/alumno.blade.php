<?php

use App\Actions\Cobros\GuardarComprobante;
use App\Enums\TipoConcepto;
use App\Models\Alumno;
use App\Models\Curso;
use App\Services\EstadoCuentaCurso;
use App\Support\Archivos;
use App\Support\Dinero;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    public Curso $curso;
    public Alumno $alumno;

    /** Para adjuntar un comprobante a un pago ya cargado. */
    public ?int $pagoComprobanteId = null;
    public $comprobante = null;

    public function mount(Curso $curso, Alumno $alumno): void
    {
        $this->authorize('view', $curso);
        // Puede tener pagos aunque ya no esté inscripto en el curso.
        abort_unless($curso->inscripciones()->where('alumno_id', $alumno->id)->exists()
            || $curso->pagos()->withTrashed()->where('alumno_id', $alumno->id)->exists(), 404);
        $this->curso = $curso->load('maestra');
        $this->alumno = $alumno;
    }

    #[On('cobros-actualizados')]
    public function refrescar(): void {}

    public function anularPago(int $id): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->curso->pagos()->where('alumno_id', $this->alumno->id)->findOrFail($id)->delete();
    }

    public function abrirComprobante(int $pagoId): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->pagoComprobanteId = $this->curso->pagos()->where('alumno_id', $this->alumno->id)->findOrFail($pagoId)->id;
        $this->comprobante = null;
        $this->resetValidation();
        $this->modal('comprobante')->show();
    }

    public function guardarComprobante(GuardarComprobante $guardar): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->validate(['comprobante' => ['required', ...array_slice(GuardarComprobante::REGLAS, 1)]],
            collect(GuardarComprobante::MENSAJES)->mapWithKeys(fn ($m, $k) => ["comprobante.$k" => $m])->all()
                + ['comprobante.required' => 'Elegí el archivo.']);

        $pago = $this->curso->pagos()->where('alumno_id', $this->alumno->id)->findOrFail($this->pagoComprobanteId);
        $archivo = $guardar($this->comprobante, $this->curso);
        GuardarComprobante::borrar($pago->comprobante_path);
        $pago->update(['comprobante_path' => $archivo['path'], 'comprobante_mime' => $archivo['mime']]);

        $this->modal('comprobante')->close();
    }

    public function with(): array
    {
        $estado = new EstadoCuentaCurso($this->curso);
        $inscripto = $estado->alumnos->contains('id', $this->alumno->id);

        return [
            'estado' => $estado,
            'inscripto' => $inscripto,
            'pagos' => $this->curso->pagos()->where('alumno_id', $this->alumno->id)
                ->with(['imputaciones.cuota.concepto' => fn ($q) => $q->withTrashed(), 'registradoPor'])
                ->latest('fecha')->latest('id')->get(),
            'puedeEditar' => auth()->user()->can('gestionarCobros', $this->curso),
        ];
    }
}; ?>

<div>
    <x-curso-nav :curso="$curso" activo="cursos.cobros" />

    <div class="mb-6 flex flex-wrap items-center gap-3">
        <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('cursos.cobros', $curso)" wire:navigate>Cobros</flux:button>
        <flux:heading size="lg">{{ $alumno->apellidoNombre() }}</flux:heading>
        @if ($inscripto)
            @php($venc = $estado->deudaAlumno($alumno->id, soloVencido: true))
            @php($pend = $estado->deudaAlumno($alumno->id))
            @if ($pend === 0)
                <flux:badge color="green">Al día</flux:badge>
            @else
                <flux:badge :color="$venc > 0 ? 'red' : 'amber'">Debe {{ Dinero::formato($pend) }}{{ $venc > 0 ? ' ('.Dinero::formato($venc).' vencido)' : '' }}</flux:badge>
            @endif
        @else
            <flux:badge>Ya no está en el curso</flux:badge>
        @endif
        <flux:spacer />
        @if ($puedeEditar && $inscripto)
            <flux:button size="sm" variant="primary" icon="plus" wire:click="$dispatch('registrar-pago', { alumnoId: {{ $alumno->id }} })">Registrar pago</flux:button>
        @endif
    </div>

    @if ($inscripto)
        <div class="mb-8 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($estado->conceptos as $c)
                <div class="rounded-xl border border-l-4 border-zinc-200 p-4 dark:border-zinc-700" style="border-left-color: {{ $c->hex() }}" wire:key="ec-{{ $c->id }}">
                    <div class="mb-2 flex items-center justify-between">
                        <a href="{{ route('cursos.cobros.concepto', [$curso, $c]) }}" wire:navigate class="font-semibold hover:underline">{{ $c->nombre }}</a>
                        @php($resumenAj = $estado->resumenExcepcion($alumno->id, $c->id))
                        @if ($resumenAj) <flux:badge size="sm" :color="str_starts_with($resumenAj, 'Exento') ? 'sky' : 'violet'">{{ $resumenAj }}</flux:badge> @endif
                    </div>
                    <div class="flex flex-wrap gap-1">
                        @foreach ($c->cuotas as $cuota)
                            @php($celda = $estado->celdas[$alumno->id][$cuota->id])
                            <button type="button" @disabled(! $puedeEditar || $celda['saldo'] === 0)
                                    @if ($puedeEditar && $celda['saldo'] > 0) wire:click="$dispatch('registrar-pago', { alumnoId: {{ $alumno->id }}, conceptoId: {{ $c->id }}, cuotaId: {{ $cuota->id }} })" @endif
                                    class="rounded px-2 py-1 text-xs {{ $celda['estado']->clases() }}"
                                    title="{{ $celda['estado']->etiqueta() }} · pagó {{ Dinero::formato($celda['pagado']) }} de {{ Dinero::formato($celda['debe']) }}">
                                {{ $c->tipo === TipoConcepto::Mensual ? mb_substr($cuota->etiqueta, 0, 3) : $cuota->etiqueta }}
                                @if ($celda['saldo'] > 0) · {{ Dinero::formato($celda['saldo']) }} @endif
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <flux:heading size="lg" class="mb-2">Pagos</flux:heading>
    @forelse ($pagos as $p)
        <div class="flex flex-wrap items-center gap-3 border-b border-zinc-200 py-2 text-sm dark:border-zinc-700" wire:key="p-{{ $p->id }}">
            <span class="w-24 text-zinc-500">{{ $p->fecha->format('d/m/Y') }}</span>
            <span class="min-w-48 flex-1">
                {{ $p->imputaciones->map(fn ($i) => ($i->cuota?->concepto?->nombre ?? '¿?').($i->cuota?->concepto?->tipo === TipoConcepto::Mensual ? ' '.$i->cuota->etiqueta : '').' ('.Dinero::formato($i->monto_centavos).')')->join(' · ') }}
                <span class="text-zinc-500">· {{ $p->medio->etiqueta() }}</span>
                @if ($p->observacion) <div class="text-xs text-zinc-500">{{ $p->observacion }}</div> @endif
            </span>
            @if ($p->comprobante_path)
                <a href="{{ Archivos::comprobante($p) }}" target="_blank" class="text-sky-600 hover:underline">Comprobante</a>
            @endif
            <span class="w-28 text-right font-medium">{{ Dinero::formato($p->total_centavos) }}</span>
            @if ($puedeEditar)
                <flux:button size="xs" variant="ghost" icon="paper-clip" wire:click="abrirComprobante({{ $p->id }})" title="{{ $p->comprobante_path ? 'Cambiar' : 'Adjuntar' }} comprobante" />
                <flux:button size="xs" variant="ghost" icon="trash" wire:click="anularPago({{ $p->id }})"
                             wire:confirm="¿Anular este pago de {{ Dinero::formato($p->total_centavos) }}? Las cuotas vuelven a quedar pendientes." />
            @endif
        </div>
    @empty
        <flux:text>Todavía no registró pagos.</flux:text>
    @endforelse

    <flux:modal name="comprobante" class="w-full md:w-[24rem]">
        <form wire:submit="guardarComprobante" class="space-y-4">
            <flux:heading size="lg">Comprobante del pago</flux:heading>
            <input type="file" wire:model="comprobante" accept="image/jpeg,image/png,image/webp,application/pdf"
                   class="block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5 dark:file:bg-zinc-700">
            <div wire:loading wire:target="comprobante" class="text-xs text-zinc-500">Subiendo…</div>
            @error('comprobante') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    @if ($puedeEditar && $inscripto)
        <livewire:cobros.registrar-pago :curso="$curso" />
    @endif
</div>
