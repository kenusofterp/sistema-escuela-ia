<?php

namespace App\Services;

use App\Enums\EstadoCuota;
use App\Enums\TipoAjuste;
use App\Models\AjusteAlumnoCuota;
use App\Models\Alumno;
use App\Models\ConceptoCobro;
use App\Models\CuotaConcepto;
use App\Models\Curso;
use App\Models\Gasto;
use App\Models\PagoImputacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Estado de cuenta de un curso: cuánto debe, pagó y adeuda cada alumno en cada cuota,
 * quiénes son morosos y la caja de cada concepto. Todo se calcula en pocas consultas.
 *
 * Debe cada cuota todo alumno inscripto en el curso, salvo que tenga un ajuste
 * (exento, o un monto propio por cuota). Moroso = saldo > 0 en una cuota ya vencida.
 */
class EstadoCuentaCurso
{
    /** @var Collection<int, ConceptoCobro> con sus cuotas cargadas */
    public Collection $conceptos;

    /** @var Collection<int, Alumno> inscriptos, en el orden del curso */
    public Collection $alumnos;

    /**
     * [alumno_id][cuota_id] => ['debe' => int, 'pagado' => int, 'saldo' => int, 'estado' => EstadoCuota]
     *
     * @var array<int, array<int, array{debe:int, pagado:int, saldo:int, estado:EstadoCuota}>>
     */
    public array $celdas = [];

    /**
     * [concepto_id] => esperado, recaudado, pendiente, vencido, gastado, caja, morosos
     *
     * @var array<int, array<string, int>>
     */
    public array $resumenConceptos = [];

    /**
     * [alumno_id][concepto_id] => ['vencido' => int, 'pendiente' => int, 'cuotas_vencidas' => list<string>]
     *
     * @var array<int, array<int, array{vencido:int, pendiente:int, cuotas_vencidas:list<string>}>>
     */
    public array $deudas = [];

    /** @var array<int, array<int, \App\Models\AjusteAlumnoConcepto>> [concepto_id][alumno_id] */
    public array $ajustes = [];

    /**
     * Excepciones en cuotas puntuales; pisan a las del concepto.
     *
     * @var array<int, array<int, AjusteAlumnoCuota>> [cuota_id][alumno_id]
     */
    public array $ajustesCuota = [];

    /** Recaudado, gastado, caja y deuda de todo el curso. @var array<string, int> */
    public array $totales = [];

    public Carbon $hoy;

    public function __construct(public Curso $curso, ?Carbon $hoy = null, bool $incluirArchivados = true)
    {
        $this->hoy = ($hoy ?? now())->copy()->startOfDay();

        $this->conceptos = $curso->conceptosCobro()
            ->when(! $incluirArchivados, fn ($q) => $q->activos())
            ->ordenados()->with(['cuotas', 'ajustes'])->get();

        $this->alumnos = $curso->inscriptosOrdenados()->map->alumno
            ->sortBy(fn (Alumno $a) => mb_strtolower($a->apellido.' '.$a->nombre))->values();

        $this->calcular();
    }

    public static function para(Curso $curso, ?Carbon $hoy = null): self
    {
        return new self($curso, $hoy);
    }

    private function calcular(): void
    {
        $cuotaIds = $this->conceptos->flatMap(fn ($c) => $c->cuotas->pluck('id'))->all();

        foreach (AjusteAlumnoCuota::whereIn('cuota_id', $cuotaIds ?: [0])->get() as $a) {
            $this->ajustesCuota[$a->cuota_id][$a->alumno_id] = $a;
        }

        // Lo pagado por cuota y alumno (pagos no anulados).
        $pagado = [];
        $recaudadoPorCuota = [];
        if ($cuotaIds) {
            PagoImputacion::query()
                ->join('pagos', 'pagos.id', '=', 'pago_imputaciones.pago_id')
                ->whereNull('pagos.deleted_at')
                ->whereIn('pago_imputaciones.cuota_id', $cuotaIds)
                ->groupBy('pago_imputaciones.cuota_id', 'pagos.alumno_id')
                ->selectRaw('pago_imputaciones.cuota_id, pagos.alumno_id, sum(pago_imputaciones.monto_centavos) as total')
                ->get()
                ->each(function ($f) use (&$pagado, &$recaudadoPorCuota) {
                    $pagado[$f->alumno_id][$f->cuota_id] = (int) $f->total;
                    $recaudadoPorCuota[$f->cuota_id] = ($recaudadoPorCuota[$f->cuota_id] ?? 0) + (int) $f->total;
                });
        }

        $gastadoPorConcepto = Gasto::where('curso_id', $this->curso->id)
            ->whereNotNull('concepto_id')
            ->groupBy('concepto_id')
            ->selectRaw('concepto_id, sum(monto_centavos) as total')
            ->pluck('total', 'concepto_id');

        $totales = ['esperado' => 0, 'recaudado' => 0, 'vencido' => 0, 'pendiente' => 0];

        foreach ($this->conceptos as $concepto) {
            $this->ajustes[$concepto->id] = $concepto->ajustes->keyBy('alumno_id')->all();
            $r = ['esperado' => 0, 'recaudado' => 0, 'pendiente' => 0, 'vencido' => 0, 'morosos' => 0];
            $morosos = [];

            foreach ($concepto->cuotas as $cuota) {
                $r['recaudado'] += $recaudadoPorCuota[$cuota->id] ?? 0;
                $vencida = $cuota->vencimiento !== null && $cuota->vencimiento->lt($this->hoy);

                foreach ($this->alumnos as $alumno) {
                    $celda = $this->celda($concepto, $cuota, $alumno->id, $pagado[$alumno->id][$cuota->id] ?? 0, $vencida);
                    $this->celdas[$alumno->id][$cuota->id] = $celda;
                    $r['esperado'] += $celda['debe'];

                    if ($celda['saldo'] > 0) {
                        $d = &$this->deudas[$alumno->id][$concepto->id];
                        $d ??= ['vencido' => 0, 'pendiente' => 0, 'cuotas_vencidas' => []];
                        $d['pendiente'] += $celda['saldo'];
                        $r['pendiente'] += $celda['saldo'];
                        if ($vencida) {
                            $d['vencido'] += $celda['saldo'];
                            $d['cuotas_vencidas'][] = $cuota->etiqueta;
                            $r['vencido'] += $celda['saldo'];
                            $morosos[$alumno->id] = true;
                        }
                        unset($d);
                    }
                }
            }

            $r['morosos'] = count($morosos);
            $r['gastado'] = (int) ($gastadoPorConcepto[$concepto->id] ?? 0);
            $r['caja'] = $r['recaudado'] - $r['gastado'];
            $this->resumenConceptos[$concepto->id] = $r;

            foreach (['esperado', 'recaudado', 'vencido', 'pendiente'] as $k) {
                $totales[$k] += $r[$k];
            }
        }

        // La caja del curso incluye todo lo cobrado (también de conceptos borrados o de alumnos que se fueron).
        $totales['recaudado_total'] = (int) $this->curso->pagos()->sum('total_centavos');
        $totales['gastado'] = (int) Gasto::where('curso_id', $this->curso->id)->sum('monto_centavos');
        $totales['gastos_sueltos'] = (int) Gasto::where('curso_id', $this->curso->id)->whereNull('concepto_id')->sum('monto_centavos');
        $totales['caja'] = $totales['recaudado_total'] - $totales['gastado'];
        $totales['morosos'] = count($this->morosos());
        $this->totales = $totales;
    }

    /** @return array{debe:int, pagado:int, saldo:int, estado:EstadoCuota} */
    private function celda(ConceptoCobro $concepto, CuotaConcepto $cuota, int $alumnoId, int $pagado, bool $vencida): array
    {
        $ajuste = $this->ajustesCuota[$cuota->id][$alumnoId] ?? $this->ajustes[$concepto->id][$alumnoId] ?? null;
        $exento = $ajuste?->tipo === TipoAjuste::Exento;
        $debe = match (true) {
            $exento => 0,
            $ajuste?->tipo === TipoAjuste::Monto => (int) $ajuste->monto_centavos,
            default => $cuota->monto_centavos,
        };
        $saldo = max(0, $debe - $pagado);

        $estado = match (true) {
            $exento && $pagado === 0 => EstadoCuota::Exento,
            $saldo === 0 => EstadoCuota::Pagado,
            $pagado > 0 => EstadoCuota::Parcial,
            $vencida => EstadoCuota::Vencido,
            default => EstadoCuota::Pendiente,
        };

        return ['debe' => $debe, 'pagado' => $pagado, 'saldo' => $saldo, 'estado' => $estado];
    }

    /**
     * Alumnos con deuda vencida (o con cualquier deuda si $soloVencido = false),
     * opcionalmente de un concepto. Cada fila: alumno, total y detalle por concepto.
     *
     * @return list<array{alumno: Alumno, total: int, conceptos: array<int, array{vencido:int, pendiente:int, cuotas_vencidas:list<string>}>}>
     */
    public function morosos(?int $conceptoId = null, bool $soloVencido = true): array
    {
        $clave = $soloVencido ? 'vencido' : 'pendiente';
        $filas = [];

        foreach ($this->alumnos as $alumno) {
            $conceptos = array_filter(
                $this->deudas[$alumno->id] ?? [],
                fn ($d, $cid) => $d[$clave] > 0 && ($conceptoId === null || $cid === $conceptoId),
                ARRAY_FILTER_USE_BOTH,
            );
            if ($conceptos) {
                $filas[] = [
                    'alumno' => $alumno,
                    'total' => array_sum(array_column($conceptos, $clave)),
                    'conceptos' => $conceptos,
                ];
            }
        }

        return $filas;
    }

    /** Saldo de cada cuota de un concepto para un alumno, de la más antigua a la más nueva (solo las que deben algo). @return array<int, int> */
    public function saldosPendientes(int $alumnoId, int $conceptoId): array
    {
        $concepto = $this->conceptos->firstWhere('id', $conceptoId);
        if (! $concepto) {
            return [];
        }

        $saldos = [];
        foreach ($concepto->cuotas as $cuota) {
            $s = $this->celdas[$alumnoId][$cuota->id]['saldo'] ?? 0;
            if ($s > 0) {
                $saldos[$cuota->id] = $s;
            }
        }

        return $saldos;
    }

    /**
     * Excepciones de un alumno en cuotas puntuales de un concepto, en el orden de las cuotas.
     *
     * @return array<int, AjusteAlumnoCuota> [cuota_id => ajuste]
     */
    public function ajustesEnCuotas(int $alumnoId, int $conceptoId): array
    {
        $concepto = $this->conceptos->firstWhere('id', $conceptoId);
        $res = [];
        foreach ($concepto?->cuotas ?? [] as $cuota) {
            if ($a = $this->ajustesCuota[$cuota->id][$alumnoId] ?? null) {
                $res[$cuota->id] = $a;
            }
        }

        return $res;
    }

    /** Texto corto de la excepción de un alumno en un concepto ("Exento", "$ 1.500", "Exento en 5 cuotas"), o null. */
    public function resumenExcepcion(int $alumnoId, int $conceptoId): ?string
    {
        if ($a = $this->ajustes[$conceptoId][$alumnoId] ?? null) {
            return $a->tipo === TipoAjuste::Exento ? 'Exento' : \App\Support\Dinero::formato($a->monto_centavos);
        }
        $enCuotas = $this->ajustesEnCuotas($alumnoId, $conceptoId);
        if (! $enCuotas) {
            return null;
        }
        $n = count($enCuotas);
        $tipos = array_unique(array_map(fn ($a) => $a->tipo, $enCuotas), SORT_REGULAR);
        $que = count($tipos) === 1 && reset($tipos) === TipoAjuste::Exento ? 'Exento' : 'Otro monto';

        return $que.' en '.$n.' '.($n === 1 ? 'cuota' : 'cuotas');
    }

    /** Lo que adeuda un alumno en total (vencido o todo). */
    public function deudaAlumno(int $alumnoId, bool $soloVencido = false): int
    {
        return array_sum(array_column($this->deudas[$alumnoId] ?? [], $soloVencido ? 'vencido' : 'pendiente'));
    }
}
