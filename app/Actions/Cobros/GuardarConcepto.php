<?php

namespace App\Actions\Cobros;

use App\Enums\TipoConcepto;
use App\Models\ConceptoCobro;
use App\Models\CuotaConcepto;
use App\Models\Curso;
use App\Support\Meses;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea o edita un concepto y mantiene sus cuotas:
 * - pago único: una cuota con el monto y el vencimiento del concepto;
 * - mensual: una cuota por mes entre mes_desde y mes_hasta, que vence el dia_vencimiento.
 *
 * $datos: nombre, descripcion, tipo, monto_centavos, color,
 *         se_repite (se cobra todos los años), vencimiento (único, Y-m-d o null), mes_desde, mes_hasta, dia_vencimiento (mensual, null = sin vencimiento)
 */
class GuardarConcepto
{
    public function __invoke(Curso $curso, array $datos, ?ConceptoCobro $concepto = null): ConceptoCobro
    {
        $tipo = $datos['tipo'] instanceof TipoConcepto ? $datos['tipo'] : TipoConcepto::from($datos['tipo']);

        if ($concepto && $concepto->tipo !== $tipo) {
            throw ValidationException::withMessages(['tipo' => 'No se puede cambiar el tipo de un concepto ya creado.']);
        }

        return DB::transaction(function () use ($curso, $datos, $concepto, $tipo) {
            $montoAnterior = $concepto?->monto_centavos;

            $campos = [
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'] ?? null,
                'tipo' => $tipo,
                'monto_centavos' => $datos['monto_centavos'],
                'color' => $datos['color'] ?? 'sky',
                'se_repite' => (bool) ($datos['se_repite'] ?? false),
            ];

            if ($concepto) {
                $concepto->update($campos);
            } else {
                $concepto = ConceptoCobro::create($campos + [
                    'escuela_id' => $curso->escuela_id,
                    'curso_id' => $curso->id,
                    'orden' => (int) $curso->conceptosCobro()->max('orden') + 1,
                ]);
            }

            if ($tipo === TipoConcepto::Unico) {
                $this->cuotaUnica($concepto, $datos['vencimiento'] ?? null);
            } else {
                $this->cuotasMensuales($concepto, $curso, (int) $datos['mes_desde'], (int) $datos['mes_hasta'],
                    isset($datos['dia_vencimiento']) && $datos['dia_vencimiento'] !== '' ? (int) $datos['dia_vencimiento'] : null,
                    $montoAnterior);
            }

            return $concepto->fresh('cuotas');
        });
    }

    private function cuotaUnica(ConceptoCobro $concepto, ?string $vencimiento): void
    {
        $cuota = $concepto->cuotas()->first();
        $campos = ['monto_centavos' => $concepto->monto_centavos, 'vencimiento' => $vencimiento ?: null];

        $cuota
            ? $cuota->update($campos)
            : $concepto->cuotas()->create($campos + ['etiqueta' => 'Única', 'orden' => 1]);
    }

    private function cuotasMensuales(ConceptoCobro $concepto, Curso $curso, int $desde, int $hasta, ?int $dia, ?int $montoAnterior): void
    {
        if ($desde < 1 || $hasta > 12 || $desde > $hasta) {
            throw ValidationException::withMessages(['mes_hasta' => 'El mes de fin tiene que ser igual o posterior al de inicio.']);
        }

        /** @var \Illuminate\Support\Collection<string, CuotaConcepto> $existentes por "Y-m" */
        $existentes = $concepto->cuotas()->get()->filter(fn ($c) => $c->periodo)->keyBy(fn ($c) => $c->periodo->format('Y-m'));
        $anio = $curso->anio_lectivo;
        $quedan = [];

        foreach (range($desde, $hasta) as $mes) {
            $periodo = Carbon::create($anio, $mes, 1);
            $vence = $dia ? $periodo->copy()->day(min($dia, $periodo->daysInMonth)) : null;
            $clave = $periodo->format('Y-m');
            $quedan[] = $clave;

            if ($cuota = $existentes->get($clave)) {
                $cambios = ['vencimiento' => $vence, 'orden' => $mes];
                // Si se cambia el monto del concepto, se actualizan las cuotas que tenían el monto anterior
                // (las que la maestra modificó a mano quedan como están).
                if ($montoAnterior !== null && $cuota->monto_centavos === $montoAnterior) {
                    $cambios['monto_centavos'] = $concepto->monto_centavos;
                }
                $cuota->update($cambios);
            } else {
                $concepto->cuotas()->create([
                    'etiqueta' => Meses::nombre($mes),
                    'periodo' => $periodo,
                    'monto_centavos' => $concepto->monto_centavos,
                    'vencimiento' => $vence,
                    'orden' => $mes,
                ]);
            }
        }

        $sobran = $existentes->reject(fn ($c, $clave) => in_array($clave, $quedan, true));
        $conPagos = $sobran->filter(fn ($c) => $c->imputaciones()->whereHas('pago')->exists());
        if ($conPagos->isNotEmpty()) {
            throw ValidationException::withMessages([
                'mes_desde' => 'No se pueden quitar meses que ya tienen pagos: '.$conPagos->pluck('etiqueta')->join(', ').'.',
            ]);
        }
        $sobran->each->delete();
    }
}
