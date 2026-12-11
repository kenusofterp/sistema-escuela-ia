<?php

namespace App\Actions\Cobros;

use App\Models\ConceptoCobro;
use App\Models\Curso;
use Illuminate\Support\Facades\DB;

/**
 * Copia un concepto con sus cuotas a un curso (el mismo u otro de la maestra, de este año o del siguiente).
 * Las fechas se corren los años de diferencia entre los cursos. No copia ajustes ni pagos.
 */
class DuplicarConcepto
{
    public function __invoke(ConceptoCobro $origen, Curso $destino): ConceptoCobro
    {
        $anios = $destino->anio_lectivo - $origen->curso->anio_lectivo;

        return DB::transaction(function () use ($origen, $destino, $anios) {
            $copia = ConceptoCobro::create([
                'escuela_id' => $destino->escuela_id,
                'curso_id' => $destino->id,
                'nombre' => $origen->curso_id === $destino->id ? $origen->nombre.' (copia)' : $origen->nombre,
                'descripcion' => $origen->descripcion,
                'tipo' => $origen->tipo,
                'se_repite' => $origen->se_repite,
                'monto_centavos' => $origen->monto_centavos,
                'color' => $origen->color,
                'orden' => (int) $destino->conceptosCobro()->max('orden') + 1,
            ]);

            foreach ($origen->cuotas as $cuota) {
                $copia->cuotas()->create([
                    'etiqueta' => $cuota->etiqueta,
                    'periodo' => $cuota->periodo?->copy()->addYears($anios),
                    'monto_centavos' => $cuota->monto_centavos,
                    'vencimiento' => $cuota->vencimiento?->copy()->addYearsNoOverflow($anios),
                    'orden' => $cuota->orden,
                ]);
            }

            return $copia;
        });
    }
}
