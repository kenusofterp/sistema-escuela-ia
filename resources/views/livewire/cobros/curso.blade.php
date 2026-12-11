<?php

use App\Actions\Cobros\CopiarConceptosQueSeRepiten;
use App\Actions\Cobros\DuplicarConcepto;
use App\Actions\Cobros\GuardarComprobante;
use App\Actions\Cobros\GuardarConcepto;
use App\Actions\Cobros\GuardarGasto;
use App\Enums\TipoConcepto;
use App\Models\ConceptoCobro;
use App\Models\Curso;
use App\Models\Gasto;
use App\Models\Pago;
use App\Services\EstadoCuentaCurso;
use App\Support\Archivos;
use App\Support\Dinero;
use App\Support\Meses;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    public Curso $curso;

    #[Url]
    public string $tab = 'conceptos';

    // Concepto (alta / edición)
    public ?int $conceptoId = null;
    public string $nombre = '';
    public string $descripcion = '';
    public string $tipo = 'unico';
    public string $monto = '';
    public string $color = 'sky';
    public string $vencimiento = '';
    public int $mes_desde = 3;
    public int $mes_hasta = 12;
    public string $dia_vencimiento = '10';
    public bool $se_repite = false;

    /** Mensaje después de traer conceptos del año anterior. */
    public string $aviso = '';

    // Duplicar
    public ?int $duplicarId = null;
    public string $destinoId = '';

    // Morosos
    #[Url(as: 'concepto')]
    public string $filtroConcepto = '';
    #[Url(as: 'todo')]
    public bool $incluirNoVencido = false;

    // Pagos
    public string $buscarPago = '';

    // Gasto (alta / edición)
    public ?int $gastoId = null;
    public string $g_fecha = '';
    public string $g_descripcion = '';
    public string $g_categoria = '';
    public string $g_proveedor = '';
    public string $g_monto = '';
    public string $g_concepto_id = '';
    public $g_comprobante = null;

    public function mount(Curso $curso): void
    {
        $this->authorize('view', $curso);
        $this->curso = $curso->load('maestra');
    }

    #[On('cobros-actualizados')]
    public function refrescar(): void {}

    // ---------- Conceptos ----------

    public function nuevoConcepto(): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->reset('conceptoId', 'nombre', 'descripcion', 'tipo', 'monto', 'color', 'vencimiento', 'mes_desde', 'mes_hasta', 'dia_vencimiento', 'se_repite');
        $this->resetValidation();
        $this->modal('concepto')->show();
    }

    public function editarConcepto(int $id): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $c = $this->conceptoDelCurso($id)->load('cuotas');
        $this->conceptoId = $c->id;
        $this->nombre = $c->nombre;
        $this->descripcion = (string) $c->descripcion;
        $this->tipo = $c->tipo->value;
        $this->monto = Dinero::paraInput($c->monto_centavos);
        $this->color = $c->color;
        $this->se_repite = $c->se_repite;
        if ($c->tipo === TipoConcepto::Unico) {
            $this->vencimiento = (string) $c->cuotas->first()?->vencimiento?->toDateString();
        } else {
            $conPeriodo = $c->cuotas->filter->periodo;
            $this->mes_desde = (int) ($conPeriodo->min(fn ($q) => $q->periodo->month) ?? 3);
            $this->mes_hasta = (int) ($conPeriodo->max(fn ($q) => $q->periodo->month) ?? 12);
            $this->dia_vencimiento = (string) ($conPeriodo->first()?->vencimiento?->day ?? '');
        }
        $this->resetValidation();
        $this->modal('concepto')->show();
    }

    public function guardarConcepto(GuardarConcepto $guardar): void
    {
        $this->authorize('gestionarCobros', $this->curso);

        $this->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'tipo' => ['required', Rule::enum(TipoConcepto::class)],
            'monto' => ['required', Dinero::regla()],
            'color' => ['required', Rule::in(ConceptoCobro::COLORES)],
            'vencimiento' => ['nullable', 'date'],
            'mes_desde' => ['required_if:tipo,mensual', 'integer', 'between:1,12'],
            'mes_hasta' => ['required_if:tipo,mensual', 'integer', 'between:1,12', 'gte:mes_desde'],
            'dia_vencimiento' => ['nullable', 'integer', 'between:1,31'],
        ], ['mes_hasta.gte' => 'El mes de fin tiene que ser igual o posterior al de inicio.', 'vencimiento.date' => 'Escribí la fecha como dd/mm/aaaa.']);

        $guardar($this->curso, [
            'nombre' => trim($this->nombre),
            'descripcion' => trim($this->descripcion) ?: null,
            'tipo' => $this->tipo,
            'monto_centavos' => Dinero::aCentavos($this->monto),
            'color' => $this->color,
            'vencimiento' => $this->vencimiento ?: null,
            'mes_desde' => $this->mes_desde,
            'mes_hasta' => $this->mes_hasta,
            'dia_vencimiento' => $this->dia_vencimiento,
            'se_repite' => $this->se_repite,
        ], $this->conceptoId ? $this->conceptoDelCurso($this->conceptoId) : null);

        $this->modal('concepto')->close();
    }

    /** Trae los conceptos que se repiten todos los años desde un curso del año anterior. */
    public function traerRepetidos(int $origenId, CopiarConceptosQueSeRepiten $copiar): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $origen = Curso::findOrFail($origenId);
        $this->authorize('view', $origen);
        abort_unless($origen->anio_lectivo < $this->curso->anio_lectivo, 404);
        $copias = $copiar($origen, $this->curso);
        $this->aviso = ($copias->isEmpty() ? 'No había conceptos nuevos para traer.' : 'Listo: se trajeron '.$copias->pluck('nombre')->join(', ').'. Revisá los montos del año nuevo.');
    }

    public function archivarConcepto(int $id): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $c = $this->conceptoDelCurso($id);
        $c->update(['archivado_at' => $c->archivado_at ? null : now()]);
    }

    public function borrarConcepto(int $id): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $c = $this->conceptoDelCurso($id);
        $tienePagos = Pago::whereHas('imputaciones.cuota', fn ($q) => $q->where('concepto_id', $c->id))->exists();
        if ($tienePagos) {
            $this->addError('concepto', "«{$c->nombre}» ya tiene pagos: archivalo en lugar de borrarlo.");

            return;
        }
        $c->delete();
    }

    public function abrirDuplicar(int $id): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->duplicarId = $this->conceptoDelCurso($id)->id;
        $this->destinoId = (string) $this->curso->id;
        $this->modal('duplicar')->show();
    }

    public function duplicar(DuplicarConcepto $duplicar): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $destino = Curso::findOrFail((int) $this->destinoId);
        $this->authorize('gestionarCobros', $destino);
        $copia = $duplicar($this->conceptoDelCurso((int) $this->duplicarId)->load('cuotas', 'curso'), $destino);
        $this->modal('duplicar')->close();

        if ($destino->id !== $this->curso->id) {
            $this->redirectRoute('cursos.cobros', $destino, navigate: true);
        }
    }

    public function ordenarConceptos(array $ids): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        foreach (array_values($ids) as $i => $id) {
            $this->curso->conceptosCobro()->whereKey((int) $id)->update(['orden' => $i + 1]);
        }
    }

    // ---------- Pagos ----------

    public function anularPago(int $id): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->curso->pagos()->findOrFail($id)->delete();
    }

    // ---------- Gastos ----------

    public function nuevoGasto(): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->reset('gastoId', 'g_descripcion', 'g_categoria', 'g_proveedor', 'g_monto', 'g_concepto_id', 'g_comprobante');
        $this->g_fecha = now()->toDateString();
        $this->resetValidation();
        $this->modal('gasto')->show();
    }

    public function editarGasto(int $id): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $g = $this->curso->gastos()->findOrFail($id);
        $this->gastoId = $g->id;
        $this->g_fecha = $g->fecha->toDateString();
        $this->g_descripcion = $g->descripcion;
        $this->g_categoria = (string) $g->categoria;
        $this->g_proveedor = (string) $g->proveedor;
        $this->g_monto = Dinero::paraInput($g->monto_centavos);
        $this->g_concepto_id = (string) $g->concepto_id;
        $this->g_comprobante = null;
        $this->resetValidation();
        $this->modal('gasto')->show();
    }

    public function guardarGasto(GuardarGasto $guardar): void
    {
        $this->authorize('gestionarCobros', $this->curso);

        $this->validate([
            'g_fecha' => ['required', 'date'],
            'g_descripcion' => ['required', 'string', 'max:200'],
            'g_categoria' => ['nullable', 'string', 'max:60'],
            'g_proveedor' => ['nullable', 'string', 'max:120'],
            'g_monto' => ['required', Dinero::regla()],
            'g_concepto_id' => ['nullable', 'integer'],
            'g_comprobante' => GuardarComprobante::REGLAS,
        ], collect(GuardarComprobante::MENSAJES)->mapWithKeys(fn ($m, $k) => ["g_comprobante.$k" => $m])->all() + ['g_fecha.date' => 'Escribí la fecha como dd/mm/aaaa.'], [
            'g_fecha' => 'fecha', 'g_descripcion' => 'descripción', 'g_monto' => 'monto',
        ]);

        $guardar($this->curso, [
            'fecha' => $this->g_fecha,
            'descripcion' => trim($this->g_descripcion),
            'categoria' => $this->g_categoria,
            'proveedor' => trim($this->g_proveedor),
            'monto_centavos' => Dinero::aCentavos($this->g_monto),
            'concepto_id' => $this->g_concepto_id !== '' ? (int) $this->g_concepto_id : null,
        ], auth()->user(), $this->g_comprobante, $this->gastoId ? $this->curso->gastos()->findOrFail($this->gastoId) : null);

        $this->modal('gasto')->close();
    }

    public function borrarGasto(int $id): void
    {
        $this->authorize('gestionarCobros', $this->curso);
        $this->curso->gastos()->findOrFail($id)->delete();
    }

    private function conceptoDelCurso(int $id): ConceptoCobro
    {
        return $this->curso->conceptosCobro()->findOrFail($id);
    }

    public function with(): array
    {
        $estado = new EstadoCuentaCurso($this->curso);
        $user = auth()->user();

        $datos = [
            'estado' => $estado,
            'puedeEditar' => $user->can('gestionarCobros', $this->curso),
            'meses' => Meses::NOMBRES,
        ];

        if ($this->tab === 'morosos') {
            $datos['morosos'] = $estado->morosos($this->filtroConcepto !== '' ? (int) $this->filtroConcepto : null, ! $this->incluirNoVencido);
        }

        if ($this->tab === 'pagos') {
            $t = mb_strtolower(trim($this->buscarPago));
            $datos['pagos'] = $this->curso->pagos()
                ->with(['alumno', 'imputaciones.cuota.concepto' => fn ($q) => $q->withTrashed(), 'registradoPor'])
                ->when($t !== '', fn ($q) => $q->whereHas('alumno', fn ($a) => $a->withTrashed()
                    ->where(fn ($a) => $a->whereRaw('lower(apellido) like ?', ["%$t%"])->orWhereRaw('lower(nombre) like ?', ["%$t%"]))))
                ->latest('fecha')->latest('id')->limit(300)->get();
        }

        if ($this->tab === 'gastos') {
            $datos['gastos'] = $this->curso->gastos()->with('concepto')->latest('fecha')->latest('id')->get();
        }

        $datos['categorias'] = Gasto::where('curso_id', $this->curso->id)->whereNotNull('categoria')
            ->distinct()->orderBy('categoria')->pluck('categoria');
        $datos['delAnioAnterior'] = $datos['puedeEditar'] ? $this->repetidosDelAnioAnterior($user) : collect();
        $datos['cursosDestino'] = $datos['puedeEditar']
            ? Curso::visiblesPara($user)->where('user_id', $user->id)->whereNull('archivado_at')
                ->where('anio_lectivo', '>=', $this->curso->anio_lectivo)->ordenados()->get()
            : collect();

        return $datos;
    }

    /**
     * Cursos del año anterior que ve el usuario con conceptos que se repiten y que este curso todavía no tiene.
     *
     * @return \Illuminate\Support\Collection<int, array{curso: Curso, conceptos: \Illuminate\Support\Collection}>
     */
    private function repetidosDelAnioAnterior(\App\Models\User $user): \Illuminate\Support\Collection
    {
        $tiene = $this->curso->conceptosCobro()->pluck('nombre')->map(fn ($n) => mb_strtolower(trim($n)))->all();

        return Curso::visiblesPara($user)->delAnio($this->curso->anio_lectivo - 1)
            ->whereHas('conceptosCobro', fn ($q) => $q->where('se_repite', true)->whereNull('archivado_at'))
            ->ordenados()->get()
            ->map(fn (Curso $c) => ['curso' => $c, 'conceptos' => CopiarConceptosQueSeRepiten::candidatos($c)
                ->reject(fn ($k) => in_array(mb_strtolower(trim($k->nombre)), $tiene, true))->values()])
            ->filter(fn ($x) => $x['conceptos']->isNotEmpty())->values();
    }
}; ?>

<div>
    <x-curso-nav :curso="$curso" activo="cursos.cobros" />

    @php
        $tabs = ['conceptos' => ['Conceptos', 'rectangle-stack'], 'morosos' => ['Quién debe', 'exclamation-circle'], 'pagos' => ['Pagos', 'banknotes'], 'gastos' => ['Gastos', 'receipt-percent']];
        $t = $estado->totales;
    @endphp

    {{-- Resumen del curso --}}
    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="text-xs text-zinc-500">Cobrado</div>
            <div class="text-xl font-semibold">{{ Dinero::formato($t['recaudado_total']) }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="text-xs text-zinc-500">Gastado</div>
            <div class="text-xl font-semibold">{{ Dinero::formato($t['gastado']) }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="text-xs text-zinc-500">En caja</div>
            <div @class(['text-xl font-semibold', 'text-red-600' => $t['caja'] < 0])>{{ Dinero::formato($t['caja']) }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="text-xs text-zinc-500">Deuda vencida</div>
            <div @class(['text-xl font-semibold', 'text-red-600' => $t['vencido'] > 0])>{{ Dinero::formato($t['vencido']) }}</div>
            <div class="text-xs text-zinc-500">{{ $t['morosos'] }} {{ $t['morosos'] === 1 ? 'alumno' : 'alumnos' }} con deuda vencida</div>
        </div>
    </div>

    <nav class="mb-6 flex flex-wrap gap-2">
        @foreach ($tabs as $clave => [$etiqueta, $icono])
            <flux:button size="sm" :variant="$tab === $clave ? 'primary' : 'ghost'" :icon="$icono" wire:click="$set('tab', '{{ $clave }}')">{{ $etiqueta }}</flux:button>
        @endforeach
        @if ($puedeEditar)
            <flux:spacer />
            <flux:button size="sm" icon="plus" wire:click="$dispatch('registrar-pago')">Registrar pago</flux:button>
        @endif
    </nav>

    @error('concepto') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" class="mb-4" /> @enderror

    {{-- ============ CONCEPTOS ============ --}}
    @if ($tab === 'conceptos')
        @if ($puedeEditar)
            <div class="mb-4">
                <flux:button variant="primary" icon="plus" wire:click="nuevoConcepto">Nuevo concepto</flux:button>
            </div>
        @endif

        @if ($aviso)
            <flux:callout variant="success" icon="check-circle" :heading="$aviso" class="mb-4" />
        @endif

        @foreach ($delAnioAnterior as $x)
            <flux:callout icon="arrow-path" class="mb-4" wire:key="anterior-{{ $x['curso']->id }}">
                <flux:callout.heading>En {{ $x['curso']->nombre() }} {{ $x['curso']->anio_lectivo }} se cobraba todos los años: {{ $x['conceptos']->pluck('nombre')->join(', ') }}</flux:callout.heading>
                <flux:callout.text>Traelos a este curso con sus cuotas y las fechas de {{ $curso->anio_lectivo }}. Después podés cambiar los montos.</flux:callout.text>
                <x-slot name="actions">
                    <flux:button size="sm" variant="primary" wire:click="traerRepetidos({{ $x['curso']->id }})">Traer</flux:button>
                </x-slot>
            </flux:callout>
        @endforeach

        @if ($estado->conceptos->isEmpty())
            <flux:callout icon="information-circle" heading="Todavía no hay nada para cobrar"
                          text="Creá un concepto por cada cosa que juntás plata: la cooperadora (cuota mensual), las carpetas, una salida… Después registrás quién pagó y el sistema te dice quién debe." />
        @else
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($estado->conceptos as $c)
                    @php($r = $estado->resumenConceptos[$c->id])
                    <div wire:key="concepto-{{ $c->id }}" @class([
                        'rounded-xl border-l-4 border border-zinc-200 p-4 dark:border-zinc-700',
                        'opacity-60' => $c->archivado(),
                    ]) style="border-left-color: {{ $c->hex() }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('cursos.cobros.concepto', [$curso, $c]) }}" wire:navigate class="text-lg font-semibold hover:underline">{{ $c->nombre }}</a>
                                <div class="text-xs text-zinc-500">
                                    {{ $c->tipo->etiqueta() }} · {{ Dinero::formato($c->monto_centavos) }}{{ $c->tipo === TipoConcepto::Mensual ? ' por mes ('.$c->cuotas->count().' cuotas)' : '' }}
                                    @if ($c->tipo === TipoConcepto::Unico && $c->cuotas->first()?->vencimiento)
                                        · vence {{ $c->cuotas->first()->vencimiento->format('d/m/Y') }}
                                    @endif
                                    @if ($c->archivado()) · <strong>archivado</strong> @endif
                                </div>
                                @if ($c->se_repite)
                                    <flux:badge size="sm" icon="arrow-path" class="mt-1">Todos los años</flux:badge>
                                @endif
                            </div>
                            @if ($puedeEditar)
                                <flux:dropdown>
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" />
                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" wire:click="editarConcepto({{ $c->id }})">Editar</flux:menu.item>
                                        <flux:menu.item icon="document-duplicate" wire:click="abrirDuplicar({{ $c->id }})">Duplicar</flux:menu.item>
                                        <flux:menu.item icon="archive-box" wire:click="archivarConcepto({{ $c->id }})">{{ $c->archivado() ? 'Desarchivar' : 'Archivar' }}</flux:menu.item>
                                        <flux:menu.item icon="trash" variant="danger" wire:click="borrarConcepto({{ $c->id }})"
                                                        wire:confirm="¿Borrar «{{ $c->nombre }}»? Solo se puede si no tiene pagos.">Borrar</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            @endif
                        </div>

                        @php($pct = $r['esperado'] > 0 ? min(100, round(100 * ($r['esperado'] - $r['pendiente']) / $r['esperado'])) : 100)
                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                            <div class="h-full rounded-full bg-green-500" style="width: {{ $pct }}%"></div>
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                            <dt class="text-zinc-500">Cobrado</dt><dd class="text-right">{{ Dinero::formato($r['recaudado']) }}</dd>
                            <dt class="text-zinc-500">Falta cobrar</dt><dd class="text-right">{{ Dinero::formato($r['pendiente']) }}</dd>
                            <dt class="text-zinc-500">Vencido</dt><dd @class(['text-right', 'font-medium text-red-600' => $r['vencido'] > 0])>{{ Dinero::formato($r['vencido']) }}</dd>
                            <dt class="text-zinc-500">Gastado</dt><dd class="text-right">{{ Dinero::formato($r['gastado']) }}</dd>
                            <dt class="font-medium">Caja</dt><dd class="text-right font-medium">{{ Dinero::formato($r['caja']) }}</dd>
                        </dl>
                        <div class="mt-3 flex items-center justify-between">
                            @if ($r['morosos'] > 0)
                                <button type="button" class="text-sm text-red-600 hover:underline"
                                        wire:click="$set('filtroConcepto', '{{ $c->id }}'); $set('tab', 'morosos')">
                                    {{ $r['morosos'] }} {{ $r['morosos'] === 1 ? 'debe' : 'deben' }} cuotas vencidas
                                </button>
                            @else
                                <span class="text-sm text-zinc-500">Nadie con deuda vencida</span>
                            @endif
                            <flux:button size="sm" :href="route('cursos.cobros.concepto', [$curso, $c])" wire:navigate icon-trailing="chevron-right">Ver</flux:button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    @endif

    {{-- ============ MOROSOS ============ --}}
    @if ($tab === 'morosos')
        <div class="mb-4 flex flex-wrap items-end gap-3">
            <flux:select wire:model.live="filtroConcepto" label="Concepto" class="max-w-64">
                <option value="">Todos</option>
                @foreach ($estado->conceptos as $c)
                    <option value="{{ $c->id }}">{{ $c->nombre }}</option>
                @endforeach
            </flux:select>
            <flux:checkbox wire:model.live="incluirNoVencido" label="Incluir lo que todavía no venció" />
            <flux:spacer />
            <flux:button size="sm" icon="arrow-down-tray"
                         :href="route('cursos.cobros.morosos', ['curso' => $curso, 'concepto' => $filtroConcepto ?: null, 'todo' => $incluirNoVencido ? 1 : null])">
                Excel
            </flux:button>
            @php($texto = collect($morosos)->map(fn ($f) => '• '.$f['alumno']->apellidoNombre().': '.Dinero::formato($f['total']).' ('.collect($f['conceptos'])->map(fn ($d, $cid) => $estado->conceptos->firstWhere('id', $cid)->nombre.($d['cuotas_vencidas'] && ! $incluirNoVencido && count($d['cuotas_vencidas']) < 12 ? ' '.implode(', ', $d['cuotas_vencidas']) : ''))->join('; ').')')->join("\n"))
            <div x-data="{ copiado: false, texto: @js($texto) }">
                <flux:button size="sm" icon="clipboard-document"
                             x-on:click="navigator.clipboard.writeText(texto); copiado = true; setTimeout(() => copiado = false, 2000)">
                    <span x-text="copiado ? '¡Copiado!' : 'Copiar lista'"></span>
                </flux:button>
            </div>
        </div>

        @if (empty($morosos))
            <flux:callout variant="success" icon="check-circle" heading="{{ $incluirNoVencido ? 'Nadie debe nada' : 'Nadie tiene deuda vencida' }}" />
        @else
            @php($cols = $estado->conceptos->when($filtroConcepto !== '', fn ($c) => $c->where('id', (int) $filtroConcepto)))
            <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="w-full text-sm">
                    <thead class="bg-zinc-50 text-left dark:bg-zinc-900">
                        <tr>
                            <th class="px-3 py-2">Alumno</th>
                            @foreach ($cols as $c)
                                <th class="px-3 py-2 text-right">{{ $c->nombre }}</th>
                            @endforeach
                            <th class="px-3 py-2 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($morosos as $f)
                            <tr wire:key="moroso-{{ $f['alumno']->id }}">
                                <td class="px-3 py-2">
                                    <a href="{{ route('cursos.cobros.alumno', [$curso, $f['alumno']]) }}" wire:navigate class="font-medium hover:underline">{{ $f['alumno']->apellidoNombre() }}</a>
                                </td>
                                @foreach ($cols as $c)
                                    @php($d = $f['conceptos'][$c->id] ?? null)
                                    <td class="px-3 py-2 text-right">
                                        @if ($d)
                                            <div class="font-medium text-red-600">{{ Dinero::formato($incluirNoVencido ? $d['pendiente'] : $d['vencido']) }}</div>
                                            @if ($d['cuotas_vencidas'])
                                                <div class="text-xs text-zinc-500">{{ implode(', ', $d['cuotas_vencidas']) }}</div>
                                            @endif
                                        @else
                                            <span class="text-zinc-400">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="px-3 py-2 text-right font-semibold">{{ Dinero::formato($f['total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    {{-- ============ PAGOS ============ --}}
    @if ($tab === 'pagos')
        <div class="mb-4 max-w-sm">
            <flux:input wire:model.live.debounce.300ms="buscarPago" icon="magnifying-glass" placeholder="Buscar alumno" size="sm" />
        </div>
        @if ($pagos->isEmpty())
            <flux:text>Todavía no hay pagos registrados.</flux:text>
        @else
            <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="w-full text-sm">
                    <thead class="bg-zinc-50 text-left dark:bg-zinc-900">
                        <tr>
                            <th class="px-3 py-2">Fecha</th>
                            <th class="px-3 py-2">Alumno</th>
                            <th class="px-3 py-2">Qué pagó</th>
                            <th class="px-3 py-2">Medio</th>
                            <th class="px-3 py-2 text-right">Monto</th>
                            <th class="px-3 py-2">Comprobante</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($pagos as $p)
                            <tr wire:key="pago-{{ $p->id }}">
                                <td class="whitespace-nowrap px-3 py-2">{{ $p->fecha->format('d/m/Y') }}</td>
                                <td class="px-3 py-2">
                                    <a href="{{ route('cursos.cobros.alumno', [$curso, $p->alumno_id]) }}" wire:navigate class="hover:underline">{{ $p->alumno?->apellidoNombre() }}</a>
                                </td>
                                <td class="px-3 py-2 text-xs">
                                    {{ $p->imputaciones->map(fn ($i) => ($i->cuota?->concepto?->nombre ?? '¿?').' '.($i->cuota?->concepto?->tipo === TipoConcepto::Mensual ? $i->cuota->etiqueta.' ' : '').'('.Dinero::formato($i->monto_centavos).')')->join(' · ') }}
                                    @if ($p->observacion) <div class="text-zinc-500">{{ $p->observacion }}</div> @endif
                                </td>
                                <td class="px-3 py-2">{{ $p->medio->etiqueta() }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right font-medium">{{ Dinero::formato($p->total_centavos) }}</td>
                                <td class="px-3 py-2">
                                    @if ($p->comprobante_path)
                                        <a href="{{ Archivos::comprobante($p) }}" target="_blank" class="inline-flex items-center gap-1 text-sky-600 hover:underline">
                                            <flux:icon :name="$p->comprobante_mime === 'application/pdf' ? 'document-text' : 'photo'" variant="micro" /> Ver
                                        </a>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-right">
                                    @if ($puedeEditar)
                                        <flux:button size="xs" variant="ghost" icon="trash" wire:click="anularPago({{ $p->id }})"
                                                     wire:confirm="¿Anular este pago de {{ Dinero::formato($p->total_centavos) }}? Las cuotas vuelven a quedar pendientes." />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    {{-- ============ GASTOS ============ --}}
    @if ($tab === 'gastos')
        @if ($puedeEditar)
            <div class="mb-4"><flux:button variant="primary" icon="plus" wire:click="nuevoGasto">Nuevo gasto</flux:button></div>
        @endif
        @if ($gastos->isEmpty())
            <flux:text>Todavía no hay gastos cargados.</flux:text>
        @else
            <div class="mb-4 flex flex-wrap gap-2 text-sm">
                @foreach ($gastos->groupBy(fn ($g) => $g->categoria ?: 'Sin categoría') as $cat => $lista)
                    <flux:badge size="sm">{{ $cat }}: {{ Dinero::formato($lista->sum('monto_centavos')) }}</flux:badge>
                @endforeach
            </div>
            <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="w-full text-sm">
                    <thead class="bg-zinc-50 text-left dark:bg-zinc-900">
                        <tr>
                            <th class="px-3 py-2">Fecha</th>
                            <th class="px-3 py-2">Descripción</th>
                            <th class="px-3 py-2">Categoría</th>
                            <th class="px-3 py-2">Sale de</th>
                            <th class="px-3 py-2 text-right">Monto</th>
                            <th class="px-3 py-2">Boleta</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($gastos as $g)
                            <tr wire:key="gasto-{{ $g->id }}">
                                <td class="whitespace-nowrap px-3 py-2">{{ $g->fecha->format('d/m/Y') }}</td>
                                <td class="px-3 py-2">{{ $g->descripcion }} @if ($g->proveedor)<span class="text-zinc-500">· {{ $g->proveedor }}</span>@endif</td>
                                <td class="px-3 py-2">{{ $g->categoria }}</td>
                                <td class="px-3 py-2">{{ $g->concepto?->nombre ?? 'Caja del curso' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right font-medium">{{ Dinero::formato($g->monto_centavos) }}</td>
                                <td class="px-3 py-2">
                                    @if ($g->comprobante_path)
                                        <a href="{{ Archivos::comprobante($g) }}" target="_blank" class="inline-flex items-center gap-1 text-sky-600 hover:underline">
                                            <flux:icon :name="$g->comprobante_mime === 'application/pdf' ? 'document-text' : 'photo'" variant="micro" /> Ver
                                        </a>
                                    @else
                                        <span class="text-xs text-amber-600">Sin boleta</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    @if ($puedeEditar)
                                        <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editarGasto({{ $g->id }})" />
                                        <flux:button size="xs" variant="ghost" icon="trash" wire:click="borrarGasto({{ $g->id }})" wire:confirm="¿Borrar este gasto?" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-zinc-50 font-semibold dark:bg-zinc-900">
                            <td class="px-3 py-2" colspan="4">Total</td>
                            <td class="px-3 py-2 text-right">{{ Dinero::formato($gastos->sum('monto_centavos')) }}</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    @endif

    {{-- ============ MODALES ============ --}}
    <flux:modal name="concepto" class="w-full md:w-[32rem]">
        <form wire:submit="guardarConcepto" class="space-y-4">
            <flux:heading size="lg">{{ $conceptoId ? 'Editar concepto' : 'Nuevo concepto' }}</flux:heading>
            <flux:input wire:model="nombre" label="Nombre" placeholder="Cooperadora, Carpeta, Salida a la granja…" required />
            <flux:radio.group wire:model.live="tipo" label="Cómo se cobra" variant="segmented">
                <flux:radio value="unico" label="Pago único" :disabled="(bool) $conceptoId" />
                <flux:radio value="mensual" label="Cuota mensual" :disabled="(bool) $conceptoId" />
            </flux:radio.group>
            <flux:input wire:model="monto" label="{{ $tipo === 'mensual' ? 'Monto por mes' : 'Monto' }}" placeholder="Ej.: 3000" inputmode="decimal" required
                        :description="$conceptoId && $tipo === 'mensual' ? 'Se actualizan los meses que tenían el monto anterior; los que cambiaste a mano quedan igual.' : null" />

            @if ($tipo === 'mensual')
                <div class="grid grid-cols-3 gap-3">
                    <flux:select wire:model="mes_desde" label="Desde">
                        @foreach ($meses as $n => $m) <option value="{{ $n }}">{{ $m }}</option> @endforeach
                    </flux:select>
                    <flux:select wire:model="mes_hasta" label="Hasta">
                        @foreach ($meses as $n => $m) <option value="{{ $n }}">{{ $m }}</option> @endforeach
                    </flux:select>
                    <flux:input type="number" min="1" max="31" wire:model="dia_vencimiento" label="Vence el día" placeholder="Sin vto." />
                </div>
            @else
                <x-fecha wire:model="vencimiento" label="Fecha límite (opcional)" description="Pasada esa fecha, quien no pagó aparece como deudor." />
            @endif

            <flux:checkbox wire:model="se_repite" label="Se cobra todos los años"
                           description="Como la cooperadora: al pasar de año, se copia solo al curso nuevo. Dejalo sin marcar si es algo de este año nomás (una salida, un acto)." />

            <flux:textarea wire:model="descripcion" label="Descripción (opcional)" rows="2" />

            <div>
                <flux:label>Color</flux:label>
                <div class="mt-1 flex gap-2">
                    @foreach (\App\Models\ConceptoCobro::COLORES as $col)
                        <button type="button" wire:click="$set('color', '{{ $col }}')" title="{{ $col }}"
                                @class(['size-7 rounded-full border-2', 'border-zinc-900 dark:border-white' => $color === $col, 'border-transparent' => $color !== $col])
                                style="background: {{ \App\Models\ConceptoCobro::HEX[$col] }}"></button>
                    @endforeach
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="duplicar" class="w-full md:w-[26rem]">
        <form wire:submit="duplicar" class="space-y-4">
            <flux:heading size="lg">Duplicar concepto</flux:heading>
            <flux:text>Se copia con sus cuotas, montos y vencimientos (sin pagos ni excepciones). Si el curso es de otro año, las fechas se corren.</flux:text>
            <flux:select wire:model="destinoId" label="A qué curso">
                @foreach ($cursosDestino as $cd)
                    <option value="{{ $cd->id }}">{{ $cd->nombre() }} · {{ $cd->anio_lectivo }}{{ $cd->id === $curso->id ? ' (este curso)' : '' }}</option>
                @endforeach
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Duplicar</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="gasto" class="w-full md:w-[30rem]">
        <form wire:submit="guardarGasto" class="space-y-4">
            <flux:heading size="lg">{{ $gastoId ? 'Editar gasto' : 'Nuevo gasto' }}</flux:heading>
            <flux:input wire:model="g_descripcion" label="Qué se compró / pagó" placeholder="Fotocopias, micro a la granja…" required />
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="g_monto" label="Monto" inputmode="decimal" required />
                <x-fecha wire:model="g_fecha" label="Fecha" />
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <flux:input wire:model="g_categoria" label="Categoría (opcional)" list="categorias-gasto" placeholder="Librería, Transporte…" />
                    <datalist id="categorias-gasto">
                        @foreach ($categorias as $cat) <option value="{{ $cat }}"></option> @endforeach
                    </datalist>
                </div>
                <flux:input wire:model="g_proveedor" label="Comercio / proveedor (opcional)" />
            </div>
            <flux:select wire:model="g_concepto_id" label="Sale de" description="Si lo pagaste con la plata de un concepto, se descuenta de su caja.">
                <option value="">Caja general del curso</option>
                @foreach ($estado->conceptos as $c)
                    <option value="{{ $c->id }}">{{ $c->nombre }}</option>
                @endforeach
            </flux:select>
            <div>
                <flux:label>Boleta o ticket (foto o PDF)</flux:label>
                <input type="file" wire:model="g_comprobante" accept="image/jpeg,image/png,image/webp,application/pdf"
                       class="mt-1 block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5 dark:file:bg-zinc-700">
                <div wire:loading wire:target="g_comprobante" class="text-xs text-zinc-500">Subiendo…</div>
                @if ($gastoId) <flux:text class="text-xs">Si no elegís un archivo, queda la boleta que ya estaba.</flux:text> @endif
                @error('g_comprobante') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    @if ($puedeEditar)
        <livewire:cobros.registrar-pago :curso="$curso" />
    @endif
</div>
