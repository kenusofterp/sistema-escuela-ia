<?php

namespace App\Actions\Cobros;

use App\Enums\TipoAjuste;
use App\Models\AjusteAlumnoConcepto;
use App\Models\AjusteAlumnoCuota;
use App\Models\Alumno;
use App\Models\ConceptoCobro;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Excepción de un alumno en un concepto, en todas las cuotas o solo en algunas.
 * Reemplaza la que tuviera antes en ese concepto (de concepto y de cuotas).
 *
 * - $tipo null: paga lo mismo que todos (borra las excepciones).
 * - $cuotaIds null: vale para todas las cuotas, incluso las que se agreguen después.
 * - $cuotaIds [...]: solo esas cuotas (por ejemplo, de marzo a julio si entró en agosto).
 */
class GuardarExcepcion
{
    /** @param list<int>|null $cuotaIds */
    public function __invoke(ConceptoCobro $concepto, Alumno $alumno, ?TipoAjuste $tipo, ?int $montoCentavos = null, ?string $motivo = null, ?array $cuotaIds = null): void
    {
        if ($tipo === TipoAjuste::Monto && ($montoCentavos === null || $montoCentavos < 0)) {
            throw ValidationException::withMessages(['ajusteMonto' => 'Escribí el monto que paga.']);
        }

        $deLaCuota = $concepto->cuotas()->pluck('id')->all();
        if ($cuotaIds !== null) {
            $cuotaIds = array_values(array_unique(array_map('intval', $cuotaIds)));
            if (! $cuotaIds) {
                throw ValidationException::withMessages(['ajusteCuotas' => 'Marcá al menos una cuota.']);
            }
            if (array_diff($cuotaIds, $deLaCuota)) {
                throw ValidationException::withMessages(['ajusteCuotas' => 'Alguna cuota no es de este concepto.']);
            }
        }

        $datos = [
            'tipo' => $tipo,
            'monto_centavos' => $tipo === TipoAjuste::Monto ? $montoCentavos : null,
            'motivo' => trim((string) $motivo) ?: null,
        ];

        DB::transaction(function () use ($concepto, $alumno, $tipo, $cuotaIds, $deLaCuota, $datos) {
            AjusteAlumnoConcepto::where('concepto_id', $concepto->id)->where('alumno_id', $alumno->id)->delete();
            AjusteAlumnoCuota::whereIn('cuota_id', $deLaCuota ?: [0])->where('alumno_id', $alumno->id)->delete();

            if ($tipo === null) {
                return;
            }

            if ($cuotaIds === null) {
                AjusteAlumnoConcepto::create($datos + ['concepto_id' => $concepto->id, 'alumno_id' => $alumno->id]);

                return;
            }

            foreach ($cuotaIds as $id) {
                AjusteAlumnoCuota::create($datos + ['cuota_id' => $id, 'alumno_id' => $alumno->id]);
            }
        });
    }
}
