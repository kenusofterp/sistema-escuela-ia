<?php

use App\Enums\TipoAjuste;
use App\Enums\TipoConcepto;
use App\Actions\Cobros\GuardarExcepcion;
use App\Models\AjusteAlumnoCuota;
use App\Models\Alumno;
use App\Models\ConceptoCobro;
use App\Models\Curso;
use App\Models\CuotaConcepto;
use App\Services\EstadoCuentaCurso;
use App\Support\Archivos;
use App\Support\Dinero;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component {
    public Curso $curso;
    public ConceptoCobro $concepto;

    // Ajuste de un alumno
    public ?int $ajusteAlumnoId = null;
    public string $ajusteTipo = '';
    public string $ajusteMonto = '';
    public string $ajusteMotivo = '';
    /** 'todas' las cuotas o solo 'algunas' */
    public string $ajusteAlcance = 'todas';
    /** @var list<string> cuotas marcadas cuando el alcance es 'algunas' */
    public array $ajusteCuotas = [];

    // Cuota (edición / alta)
    public ?int $cuotaId = null;
    public string $c_etiqueta = '';
    public string $c_monto = '';
    public string $c_vencimiento = '';

    public function mount(Curso $curso, ConceptoCobro $concepto): void
    {
        $this->authorize('view', $curso);
        abort_unless($concepto->curso_id === $curso->id, 404);
        $this->curso = $curso->load('maestra');
        $this->concepto = $concepto;
    }

    #[On('cobros-actualizados')]
    public function refrescar(): void {}

    // ---------- Ajustes (exento / monto propio), en todas las cuotas o en algunas ----------

    public function abrirAjuste(int $alumnoId): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->alumnoInscripto($alumnoId);
        $cuotaIds = $this->concepto->cuotas()->pluck('id');
        $a = $this->concepto->ajustes()->where('alumno_id', $alumnoId)->first();
        $enCuotas = AjusteAlumnoCuota::whereIn('cuota_id', $cuotaIds)->where('alumno_id', $alumnoId)->get();
        $base = $a ?? $enCuotas->first();

        $this->ajusteAlumnoId = $alumnoId;
        $this->ajusteTipo = $base?->tipo->value ?? '';
        $this->ajusteMonto = Dinero::paraInput($base?->monto_centavos);
        $this->ajusteMotivo = (string) $base?->motivo;
        $this->ajusteAlcance = ! $a && $enCuotas->isNotEmpty() ? 'algunas' : 'todas';
        $this->ajusteCuotas = $enCuotas->pluck('cuota_id')->map(fn ($id) => (string) $id)->all();
        $this->resetValidation();
        $this->modal('ajuste')->show();
    }

    /** Atajo "entró en ...": marca todas las cuotas anteriores a la elegida. */
    public function marcarAnterioresA(string $cuotaId): void
    {
        $cuotas = $this->concepto->cuotas()->get()->values();
        $pos = $cuotas->search(fn ($c) => $c->id === (int) $cuotaId);
        if ($pos === false) {
            return;
        }
        $this->ajusteCuotas = $cuotas->take($pos)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function guardarAjuste(GuardarExcepcion $guardar): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $alumno = $this->alumnoInscripto((int) $this->ajusteAlumnoId);

        $this->validate([
            'ajusteTipo' => ['nullable', Rule::enum(TipoAjuste::class)],
            'ajusteMonto' => $this->ajusteTipo === 'monto' ? ['required', Dinero::regla(permitirCero: true)] : ['nullable'],
            'ajusteMotivo' => ['nullable', 'string', 'max:200'],
            'ajusteAlcance' => ['required', Rule::in(['todas', 'algunas'])],
            'ajusteCuotas' => $this->ajusteTipo !== '' && $this->ajusteAlcance === 'algunas' ? ['required', 'array', 'min:1'] : ['array'],
        ], ['ajusteCuotas.required' => 'Marcá al menos una cuota.', 'ajusteCuotas.min' => 'Marcá al menos una cuota.'], ['ajusteMonto' => 'monto']);

        $guardar(
            $this->concepto,
            $alumno,
            $this->ajusteTipo === '' ? null : TipoAjuste::from($this->ajusteTipo),
            $this->ajusteTipo === 'monto' ? Dinero::aCentavos($this->ajusteMonto) : null,
            $this->ajusteMotivo,
            $this->ajusteAlcance === 'algunas' ? array_map('intval', $this->ajusteCuotas) : null,
        );

        $this->modal('ajuste')->close();
    }

    // ---------- Cuotas ----------

    public function editarCuota(?int $id = null): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $c = $id ? $this->concepto->cuotas()->findOrFail($id) : null;
        $this->cuotaId = $c?->id;
        $this->c_etiqueta = $c?->etiqueta ?? '';
        $this->c_monto = Dinero::paraInput($c?->monto_centavos ?? $this->concepto->monto_centavos);
        $this->c_vencimiento = (string) $c?->vencimiento?->toDateString();
        $this->resetValidation();
        $this->modal('cuota')->show();
    }

    public function guardarCuota(): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->validate([
            'c_etiqueta' => ['required', 'string', 'max:60'],
            'c_monto' => ['required', Dinero::regla()],
            'c_vencimiento' => ['nullable', 'date'],
        ], ['c_vencimiento.date' => 'Escribí la fecha como dd/mm/aaaa.'], ['c_etiqueta' => 'nombre', 'c_monto' => 'monto', 'c_vencimiento' => 'vencimiento']);

        $campos = [
            'etiqueta' => trim($this->c_etiqueta),
            'monto_centavos' => Dinero::aCentavos($this->c_monto),
            'vencimiento' => $this->c_vencimiento ?: null,
        ];

        if ($this->cuotaId) {
            $this->concepto->cuotas()->findOrFail($this->cuotaId)->update($campos);
        } else {
            $this->concepto->cuotas()->create($campos + ['orden' => (int) $this->concepto->cuotas()->max('orden') + 1]);
        }

        $this->modal('cuota')->close();
    }

    public function borrarCuota(int $id): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $cuota = $this->concepto->cuotas()->findOrFail($id);
        if ($cuota->imputaciones()->whereHas('pago')->exists()) {
            $this->addError('cuota', "«{$cuota->etiqueta}» ya tiene pagos: no se puede borrar.");

            return;
        }
        if ($this->concepto->cuotas()->count() <= 1) {
            $this->addError('cuota', 'El concepto tiene que tener al menos una cuota.');

            return;
        }
        $cuota->delete();
        $this->modal('cuota')->close();
    }

    private function alumnoInscripto(int $alumnoId): Alumno
    {
        return $this->curso->inscripciones()->where('alumno_id', $alumnoId)->firstOrFail()->alumno;
    }

    public function with(): array
    {
        $estado = new EstadoCuentaCurso($this->curso);

        return [
            'estado' => $estado,
            'cuotas' => $estado->conceptos->firstWhere('id', $this->concepto->id)?->cuotas ?? collect(),
            'resumen' => $estado->resumenConceptos[$this->concepto->id] ?? null,
            'ajustes' => $estado->ajustes[$this->concepto->id] ?? [],
            'gastos' => $this->concepto->gastos()->latest('fecha')->get(),
            'puedeEditar' => auth()->user()->can('gestionarCobros', $this->curso) && ! $this->concepto->archivado(),
        ];
    }
}; ?>

<div>
    <x-curso-nav :curso="$curso" activo="cursos.cobros" />

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('cursos.cobros', $curso)" wire:navigate>Cobros</flux:button>
        <span class="inline-block size-3 rounded-full" style="background: {{ $concepto->hex() }}"></span>
        <flux:heading size="lg">{{ $concepto->nombre }}</flux:heading>
        <flux:text>{{ $concepto->tipo->etiqueta() }} · {{ Dinero::formato($concepto->monto_centavos) }}{{ $concepto->tipo === TipoConcepto::Mensual ? ' por mes' : '' }}</flux:text>
        @if ($concepto->archivado()) <flux:badge size="sm">Archivado</flux:badge> @endif
        <flux:spacer />
        @if ($puedeEditar)
            <flux:button size="sm" icon="plus" variant="primary" wire:click="$dispatch('registrar-pago', { conceptoId: {{ $concepto->id }} })">Registrar pago</flux:button>
        @endif
    </div>
    @if ($concepto->descripcion) <flux:text class="mb-4">{{ $concepto->descripcion }}</flux:text> @endif

    @if ($resumen)
        <div class="mb-6 flex flex-wrap gap-x-6 gap-y-1 text-sm">
            <span>Esperado: <strong>{{ Dinero::formato($resumen['esperado']) }}</strong></span>
            <span>Cobrado: <strong>{{ Dinero::formato($resumen['recaudado']) }}</strong></span>
            <span>Falta: <strong>{{ Dinero::formato($resumen['pendiente']) }}</strong></span>
            <span>Vencido: <strong @class(['text-red-600' => $resumen['vencido'] > 0])>{{ Dinero::formato($resumen['vencido']) }}</strong></span>
            <span>Gastado: <strong>{{ Dinero::formato($resumen['gastado']) }}</strong></span>
            <span>Caja: <strong>{{ Dinero::formato($resumen['caja']) }}</strong></span>
        </div>
    @endif

    @error('cuota') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" class="mb-4" /> @enderror

    <div class="mb-2 flex flex-wrap gap-3 text-xs">
        @foreach (\App\Enums\EstadoCuota::cases() as $e)
            <span class="inline-flex items-center gap-1"><span class="rounded px-1.5 py-0.5 {{ $e->clases() }}">{{ $e->etiqueta() }}</span></span>
        @endforeach
        @if ($puedeEditar) <span class="text-zinc-500">· Tocá una celda para registrar el pago.</span> @endif
    </div>

    @if ($estado->alumnos->isEmpty())
        <flux:callout icon="information-circle" heading="El curso no tiene alumnos" text="Cargalos en la pestaña Alumnos." />
    @else
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
            <table class="w-full text-sm">
                <thead class="bg-zinc-50 dark:bg-zinc-900">
                    <tr>
                        <th class="sticky left-0 bg-zinc-50 px-3 py-2 text-left dark:bg-zinc-900">Alumno</th>
                        @foreach ($cuotas as $cuota)
                            <th class="whitespace-nowrap px-2 py-2 text-center font-medium">
                                @if ($puedeEditar)
                                    <button type="button" class="hover:underline" wire:click="editarCuota({{ $cuota->id }})" title="Editar cuota">{{ $cuota->etiqueta }}</button>
                                @else
                                    {{ $cuota->etiqueta }}
                                @endif
                                <div class="text-[11px] font-normal text-zinc-500">
                                    {{ Dinero::formato($cuota->monto_centavos) }}@if ($cuota->vencimiento) · {{ $cuota->vencimiento->format('d/m') }}@endif
                                </div>
                            </th>
                        @endforeach
                        @if ($puedeEditar)
                            <th class="px-2 py-2"><flux:button size="xs" variant="ghost" icon="plus" wire:click="editarCuota" title="Agregar cuota" /></th>
                        @endif
                        <th class="px-3 py-2 text-right">Debe</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($estado->alumnos as $a)
                        @php($aj = $ajustes[$a->id] ?? null)
                        @php($debe = $estado->deudas[$a->id][$concepto->id]['pendiente'] ?? 0)
                        <tr wire:key="fila-{{ $a->id }}">
                            <td class="sticky left-0 bg-white px-3 py-1.5 dark:bg-zinc-800">
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('cursos.cobros.alumno', [$curso, $a]) }}" wire:navigate class="whitespace-nowrap hover:underline">{{ $a->apellidoNombre() }}</a>
                                    @if ($resumenAj = $estado->resumenExcepcion($a->id, $concepto->id))
                                        @php($motivoAj = ($aj ?? collect($estado->ajustesEnCuotas($a->id, $concepto->id))->first())?->motivo)
                                        <flux:badge size="sm" :color="str_starts_with($resumenAj, 'Exento') ? 'sky' : 'violet'" title="{{ $motivoAj }}">{{ $resumenAj }}</flux:badge>
                                    @endif
                                    @if ($puedeEditar)
                                        <button type="button" wire:click="abrirAjuste({{ $a->id }})" class="text-zinc-400 hover:text-zinc-700 dark:hover:text-white" title="Exento o monto distinto">
                                            <flux:icon name="adjustments-horizontal" variant="micro" />
                                        </button>
                                    @endif
                                </div>
                            </td>
                            @foreach ($cuotas as $cuota)
                                @php($celda = $estado->celdas[$a->id][$cuota->id] ?? null)
                                <td class="px-1 py-1 text-center">
                                    @if ($celda)
                                        <button type="button" @disabled(! $puedeEditar || $celda['saldo'] === 0)
                                                @if ($puedeEditar && $celda['saldo'] > 0) wire:click="$dispatch('registrar-pago', { alumnoId: {{ $a->id }}, conceptoId: {{ $concepto->id }}, cuotaId: {{ $cuota->id }} })" @endif
                                                title="{{ $celda['estado']->etiqueta() }} · pagó {{ Dinero::formato($celda['pagado']) }} de {{ Dinero::formato($celda['debe']) }}"
                                                class="w-full rounded px-1.5 py-1 text-xs {{ $celda['estado']->clases() }} {{ $puedeEditar && $celda['saldo'] > 0 ? 'cursor-pointer hover:ring-2 hover:ring-zinc-400' : '' }}">
                                            @switch($celda['estado'])
                                                @case(\App\Enums\EstadoCuota::Pagado) ✓ @break
                                                @case(\App\Enums\EstadoCuota::Exento) — @break
                                                @case(\App\Enums\EstadoCuota::Parcial) {{ Dinero::formato($celda['pagado']) }} @break
                                                @default {{ Dinero::formato($celda['saldo']) }}
                                            @endswitch
                                        </button>
                                    @endif
                                </td>
                            @endforeach
                            @if ($puedeEditar) <td></td> @endif
                            <td @class(['whitespace-nowrap px-3 py-1.5 text-right font-medium', 'text-red-600' => ($estado->deudas[$a->id][$concepto->id]['vencido'] ?? 0) > 0])>
                                {{ $debe ? Dinero::formato($debe) : '' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <section class="mt-8">
        <div class="mb-2 flex items-center justify-between">
            <flux:heading size="lg">Gastos de este concepto</flux:heading>
            <flux:button size="sm" variant="ghost" :href="route('cursos.cobros', ['curso' => $curso, 'tab' => 'gastos'])" wire:navigate>Cargar o ver todos los gastos</flux:button>
        </div>
        @forelse ($gastos as $g)
            <div class="flex items-center gap-3 border-b border-zinc-200 py-2 text-sm dark:border-zinc-700" wire:key="g-{{ $g->id }}">
                <span class="w-24 text-zinc-500">{{ $g->fecha->format('d/m/Y') }}</span>
                <span class="flex-1">{{ $g->descripcion }}</span>
                @if ($g->comprobante_path)
                    <a href="{{ Archivos::comprobante($g) }}" target="_blank" class="text-sky-600 hover:underline">Boleta</a>
                @endif
                <span class="font-medium">{{ Dinero::formato($g->monto_centavos) }}</span>
            </div>
        @empty
            <flux:text>Sin gastos asociados.</flux:text>
        @endforelse
    </section>

    <flux:modal name="ajuste" class="w-full md:w-[26rem]">
        <form wire:submit="guardarAjuste" class="space-y-4">
            <flux:heading size="lg">Excepción para {{ $ajusteAlumnoId ? $estado->alumnos->firstWhere('id', $ajusteAlumnoId)?->apellidoNombre() : '' }}</flux:heading>
            <flux:radio.group wire:model.live="ajusteTipo" label="En {{ $concepto->nombre }}">
                <flux:radio value="" label="Paga lo mismo que todos" />
                <flux:radio value="exento" label="No paga (exento)" />
                <flux:radio value="monto" label="Paga otro monto{{ $concepto->tipo === TipoConcepto::Mensual ? ' por mes' : '' }}" />
            </flux:radio.group>
            @if ($ajusteTipo === 'monto')
                <flux:input wire:model="ajusteMonto" label="Monto{{ $cuotas->count() > 1 ? ' de cada cuota' : '' }}" inputmode="decimal" />
            @endif
            @if ($ajusteTipo !== '' && $cuotas->count() > 1)
                <flux:radio.group wire:model.live="ajusteAlcance" label="¿En qué cuotas?" variant="segmented">
                    <flux:radio value="todas" label="En todas" />
                    <flux:radio value="algunas" label="Solo en algunas" />
                </flux:radio.group>
                @if ($ajusteAlcance === 'algunas')
                    <div class="space-y-2">
                        <flux:select wire:change="marcarAnterioresA($event.target.value)" label="Atajo: entró en…" description="Marca las cuotas anteriores a ese mes (las que no le toca pagar).">
                            <option value="">Elegí…</option>
                            @foreach ($cuotas->skip(1) as $q)
                                <option value="{{ $q->id }}">{{ $q->etiqueta }}</option>
                            @endforeach
                        </flux:select>
                        <div class="grid grid-cols-3 gap-x-3 gap-y-1 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            @foreach ($cuotas as $q)
                                <label class="flex items-center gap-2 text-sm" wire:key="aj-cuota-{{ $q->id }}">
                                    <input type="checkbox" value="{{ $q->id }}" wire:model.live="ajusteCuotas" class="rounded border-zinc-300"> {{ $q->etiqueta }}
                                </label>
                            @endforeach
                        </div>
                        @error('ajusteCuotas') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
                    </div>
                @endif
            @endif
            @if ($ajusteTipo !== '')
                <flux:input wire:model="ajusteMotivo" label="Motivo (opcional)" placeholder="Beca, hermanos…" maxlength="200" />
            @endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="cuota" class="w-full md:w-[24rem]">
        <form wire:submit="guardarCuota" class="space-y-4">
            <flux:heading size="lg">{{ $cuotaId ? 'Editar cuota' : 'Nueva cuota' }}</flux:heading>
            <flux:input wire:model="c_etiqueta" label="Nombre" placeholder="Marzo, 2ª cuota…" required />
            <flux:input wire:model="c_monto" label="Monto" inputmode="decimal" required description="Los alumnos con monto propio pagan el suyo." />
            <x-fecha wire:model="c_vencimiento" label="Vencimiento (opcional)" />
            <div class="flex justify-between gap-2">
                @if ($cuotaId)
                    <flux:button variant="danger" icon="trash" wire:click="borrarCuota({{ $cuotaId }})" wire:confirm="¿Borrar esta cuota?">Borrar</flux:button>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>

    @if ($puedeEditar)
        <livewire:cobros.registrar-pago :curso="$curso" />
    @endif
</div>
