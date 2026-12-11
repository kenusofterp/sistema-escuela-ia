<?php

namespace App\Actions\Cobros;

use App\Enums\MedioPago;
use App\Models\Alumno;
use App\Models\CuotaConcepto;
use App\Models\Curso;
use App\Models\Pago;
use App\Models\User;
use App\Services\EstadoCuentaCurso;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra lo que entregó una familia y lo reparte entre cuotas (imputaciones).
 * Una transferencia puede cubrir varios meses, o solo una parte de una cuota.
 */
class RegistrarPago
{
    public function __construct(private GuardarComprobante $guardarComprobante) {}

    /**
     * Reparte un monto entre las cuotas pendientes de un concepto, de la más antigua a la más nueva.
     * Lo que sobra (si paga de más) queda sin imputar y se devuelve aparte.
     *
     * @return array{imputaciones: array<int, int>, sobrante: int}
     */
    public static function distribuir(EstadoCuentaCurso $estado, int $alumnoId, int $conceptoId, int $centavos): array
    {
        $imp = [];
        foreach ($estado->saldosPendientes($alumnoId, $conceptoId) as $cuotaId => $saldo) {
            if ($centavos <= 0) {
                break;
            }
            $imp[$cuotaId] = min($saldo, $centavos);
            $centavos -= $imp[$cuotaId];
        }

        return ['imputaciones' => $imp, 'sobrante' => max(0, $centavos)];
    }

    /**
     * @param  array<int, int>  $imputaciones  [cuota_id => centavos]
     */
    public function __invoke(
        Curso $curso,
        Alumno $alumno,
        array $imputaciones,
        string $fecha,
        MedioPago $medio,
        User $user,
        ?UploadedFile $comprobante = null,
        ?string $observacion = null,
    ): Pago {
        $imputaciones = array_filter(array_map('intval', $imputaciones), fn ($m) => $m !== 0);
        if (! $imputaciones) {
            throw ValidationException::withMessages(['monto' => 'Indicá cuánto se paga de cada cuota.']);
        }
        if (min($imputaciones) < 0) {
            throw ValidationException::withMessages(['monto' => 'Los montos no pueden ser negativos.']);
        }
        if (! $curso->inscripciones()->where('alumno_id', $alumno->id)->exists()) {
            throw ValidationException::withMessages(['alumno' => 'El alumno no está inscripto en este curso.']);
        }

        $cuotas = CuotaConcepto::whereIn('id', array_keys($imputaciones))
            ->whereHas('concepto', fn ($q) => $q->where('curso_id', $curso->id))
            ->get()->keyBy('id');
        if ($cuotas->count() !== count($imputaciones)) {
            throw ValidationException::withMessages(['monto' => 'Alguna cuota no es de este curso.']);
        }

        $estado = new EstadoCuentaCurso($curso);
        foreach ($imputaciones as $cuotaId => $monto) {
            $saldo = $estado->celdas[$alumno->id][$cuotaId]['saldo'] ?? 0;
            if ($monto > $saldo) {
                $c = $cuotas[$cuotaId];
                throw ValidationException::withMessages([
                    'monto' => "En {$c->concepto->nombre} · {$c->etiqueta} el saldo es ".\App\Support\Dinero::formato($saldo).': no se puede cobrar más.',
                ]);
            }
        }

        $archivo = $comprobante ? ($this->guardarComprobante)($comprobante, $curso) : null;

        try {
            return DB::transaction(function () use ($curso, $alumno, $imputaciones, $fecha, $medio, $user, $archivo, $observacion) {
                $pago = Pago::create([
                    'escuela_id' => $curso->escuela_id,
                    'curso_id' => $curso->id,
                    'alumno_id' => $alumno->id,
                    'fecha' => $fecha,
                    'medio' => $medio,
                    'total_centavos' => array_sum($imputaciones),
                    'comprobante_path' => $archivo['path'] ?? null,
                    'comprobante_mime' => $archivo['mime'] ?? null,
                    'observacion' => $observacion ?: null,
                    'registrado_por' => $user->id,
                ]);

                foreach ($imputaciones as $cuotaId => $monto) {
                    $pago->imputaciones()->create(['cuota_id' => $cuotaId, 'monto_centavos' => $monto]);
                }

                return $pago;
            });
        } catch (\Throwable $e) {
            GuardarComprobante::borrar($archivo['path'] ?? null);
            throw $e;
        }
    }
}
