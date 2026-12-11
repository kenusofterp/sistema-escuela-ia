<?php

use App\Actions\Cobros\GuardarComprobante;
use App\Actions\Cobros\RegistrarPago;
use App\Enums\MedioPago;
use App\Models\Alumno;
use App\Models\Curso;
use App\Services\EstadoCuentaCurso;
use App\Support\Dinero;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Modal para registrar un pago. Se abre con el evento "registrar-pago"
 * (alumnoId, conceptoId y cuotaId opcionales) desde cualquier pantalla de cobros.
 */
new class extends Component {
    use WithFileUploads;

    public Curso $curso;

    public ?int $alumnoId = null;
    /** '' = repartir a mano entre varios conceptos */
    public string $conceptoId = '';
    public string $monto = '';
    public string $fecha = '';
    public string $medio = 'transferencia';
    public string $observacion = '';
    public $comprobante = null;

    /** [cuota_id => "monto"] lo que se aplica a cada cuota */
    public array $reparto = [];

    #[On('registrar-pago')]
    public function abrir(?int $alumnoId = null, ?int $conceptoId = null, ?int $cuotaId = null): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->reset('monto', 'observacion', 'comprobante', 'reparto');
        $this->resetValidation();
        $this->alumnoId = $alumnoId;
        $this->conceptoId = $conceptoId ? (string) $conceptoId : '';
        $this->fecha = now()->toDateString();
        $this->medio = 'transferencia';

        if ($alumnoId && $cuotaId) {
            // Desde una celda de la grilla: se propone pagar el saldo de esa cuota.
            $saldo = $this->estado()->celdas[$alumnoId][$cuotaId]['saldo'] ?? 0;
            if ($saldo > 0) {
                $this->reparto = [$cuotaId => Dinero::paraInput($saldo)];
                $this->monto = Dinero::paraInput($saldo);
            }
        }

        $this->modal('registrar-pago')->show();
    }

    public function updatedAlumnoId(): void
    {
        $this->repartir();
    }

    public function updatedConceptoId(): void
    {
        $this->repartir();
    }

    public function updatedMonto(): void
    {
        $this->repartir();
    }

    /** Reparte el monto entre las cuotas pendientes del concepto, de la más antigua a la más nueva. */
    public function repartir(): void
    {
        $this->reparto = [];
        $centavos = Dinero::aCentavos($this->monto);
        if (! $this->alumnoId || ! $this->conceptoId || ! $centavos || $centavos < 0) {
            return;
        }

        $r = RegistrarPago::distribuir($this->estado(), $this->alumnoId, (int) $this->conceptoId, $centavos);
        $this->reparto = array_map(fn ($c) => Dinero::paraInput($c), $r['imputaciones']);
    }

    public function guardar(RegistrarPago $registrar): void
    {
        $this->authorize('gestionarCobros', $this->curso);

        $this->validate([
            'alumnoId' => ['required', 'integer'],
            'fecha' => ['required', 'date', 'before_or_equal:'.now()->addDay()->toDateString()],
            'medio' => ['required', Rule::enum(MedioPago::class)],
            'observacion' => ['nullable', 'string', 'max:300'],
            'comprobante' => GuardarComprobante::REGLAS,
            'reparto.*' => ['nullable', Dinero::regla(permitirCero: true)],
        ], collect(GuardarComprobante::MENSAJES)->mapWithKeys(fn ($m, $k) => ["comprobante.$k" => $m])->all()
            + ['alumnoId.required' => 'Elegí el alumno.', 'fecha.before_or_equal' => 'La fecha del pago no puede ser futura.', 'fecha.date' => 'Escribí la fecha como dd/mm/aaaa.'], ['reparto.*' => 'monto']);

        $imputaciones = [];
        foreach ($this->reparto as $cuotaId => $valor) {
            $c = Dinero::aCentavos((string) $valor);
            if ($c) {
                $imputaciones[(int) $cuotaId] = $c;
            }
        }

        $alumno = Alumno::findOrFail($this->alumnoId);
        $registrar($this->curso, $alumno, $imputaciones, $this->fecha, MedioPago::from($this->medio), auth()->user(),
            $this->comprobante, $this->observacion);

        $this->modal('registrar-pago')->close();
        $this->reset('monto', 'observacion', 'comprobante', 'reparto');
        $this->dispatch('cobros-actualizados');
    }

    private function estado(): EstadoCuentaCurso
    {
        return new EstadoCuentaCurso($this->curso);
    }

    public function with(): array
    {
        $estado = $this->estado();
        $pendientes = collect();

        if ($this->alumnoId) {
            foreach ($estado->conceptos as $concepto) {
                if ($this->conceptoId !== '' && $concepto->id !== (int) $this->conceptoId) {
                    continue;
                }
                foreach ($concepto->cuotas as $cuota) {
                    $celda = $estado->celdas[$this->alumnoId][$cuota->id] ?? null;
                    if ($celda && ($celda['saldo'] > 0 || isset($this->reparto[$cuota->id]))) {
                        $pendientes->push(['concepto' => $concepto, 'cuota' => $cuota, 'celda' => $celda]);
                    }
                }
            }
        }

        $total = array_sum(array_map(fn ($v) => max(0, (int) Dinero::aCentavos((string) $v)), $this->reparto));
        $montoC = Dinero::aCentavos($this->monto);

        return [
            'alumnos' => $estado->alumnos,
            'conceptos' => $estado->conceptos->reject->archivado(),
            'pendientes' => $pendientes,
            'total' => $total,
            'sobrante' => $montoC !== null && $montoC > $total ? $montoC - $total : 0,
        ];
    }
}; ?>

<div>
    <flux:modal name="registrar-pago" class="w-full md:w-[34rem]">
        <form wire:submit="guardar" class="space-y-4">
            <flux:heading size="lg">Registrar pago</flux:heading>

            <div class="grid gap-3 sm:grid-cols-2">
                <flux:select wire:model.live="alumnoId" label="Alumno">
                    <option value="">Elegí…</option>
                    @foreach ($alumnos as $a)
                        <option value="{{ $a->id }}">{{ $a->apellidoNombre() }}</option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="conceptoId" label="Concepto">
                    <option value="">Varios (repartir a mano)</option>
                    @foreach ($conceptos as $c)
                        <option value="{{ $c->id }}">{{ $c->nombre }}</option>
                    @endforeach
                </flux:select>
            </div>

            @if ($conceptoId !== '')
                <flux:input wire:model.live.debounce.400ms="monto" label="Monto recibido" placeholder="Ej.: 3000" inputmode="decimal"
                            description="Se reparte solo entre las cuotas que debe, empezando por la más vieja. Podés corregirlo abajo." />
            @endif

            @if ($alumnoId)
                <div>
                    <flux:label>Qué paga</flux:label>
                    @if ($pendientes->isEmpty())
                        <flux:text class="mt-1">No debe nada {{ $conceptoId !== '' ? 'de este concepto' : '' }}.</flux:text>
                    @else
                        <div class="mt-1 max-h-64 divide-y divide-zinc-200 overflow-y-auto rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                            @foreach ($pendientes as $p)
                                <div class="flex items-center gap-3 px-3 py-1.5 text-sm" wire:key="rep-{{ $p['cuota']->id }}">
                                    <div class="min-w-0 flex-1">
                                        <span class="font-medium">{{ $p['concepto']->nombre }}</span> · {{ $p['cuota']->etiqueta }}
                                        <div class="text-xs text-zinc-500">
                                            Debe {{ Dinero::formato($p['celda']['saldo']) }}
                                            @if ($p['cuota']->vencimiento) · vence {{ $p['cuota']->vencimiento->format('d/m') }} @endif
                                        </div>
                                    </div>
                                    <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="reparto.{{ $p['cuota']->id }}"
                                           class="w-28 rounded-md border border-zinc-300 bg-transparent px-2 py-1 text-right text-sm dark:border-zinc-600"
                                           placeholder="0">
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div class="mt-2 flex justify-between text-sm">
                        <span>Total del pago</span>
                        <span class="font-semibold">{{ Dinero::formato($total) }}</span>
                    </div>
                    @if ($sobrante > 0)
                        <flux:text class="text-amber-600">Sobran {{ Dinero::formato($sobrante) }}: no hay más cuotas pendientes de este concepto para aplicarlos.</flux:text>
                    @endif
                    @error('reparto.*') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
                </div>
            @endif
            @error('monto') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" /> @enderror
            @error('alumno') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" /> @enderror

            <div class="grid gap-3 sm:grid-cols-2">
                <x-fecha wire:model="fecha" label="Fecha" />
                <flux:select wire:model.live="medio" label="Medio">
                    @foreach (MedioPago::cases() as $m)
                        <option value="{{ $m->value }}">{{ $m->etiqueta() }}</option>
                    @endforeach
                </flux:select>
            </div>

            <div>
                <flux:label>Comprobante {{ $medio === 'transferencia' ? 'de la transferencia' : '' }} (opcional)</flux:label>
                <input type="file" wire:model="comprobante" accept="image/jpeg,image/png,image/webp,application/pdf"
                       class="mt-1 block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5 dark:file:bg-zinc-700">
                <div wire:loading wire:target="comprobante" class="text-xs text-zinc-500">Subiendo…</div>
                @error('comprobante') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
            </div>

            <flux:input wire:model="observacion" label="Observación (opcional)" maxlength="300" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="$total <= 0">Guardar pago</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
