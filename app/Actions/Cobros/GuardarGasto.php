<?php

namespace App\Actions\Cobros;

use App\Models\Curso;
use App\Models\Gasto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Alta o edición de un gasto del curso. $datos: fecha, descripcion, categoria, proveedor,
 * monto_centavos, concepto_id (null = gasto suelto). Si llega un comprobante nuevo reemplaza al anterior.
 */
class GuardarGasto
{
    public function __construct(private GuardarComprobante $guardarComprobante) {}

    public function __invoke(Curso $curso, array $datos, User $user, ?UploadedFile $comprobante = null, ?Gasto $gasto = null): Gasto
    {
        if (! empty($datos['concepto_id']) && ! $curso->conceptosCobro()->whereKey($datos['concepto_id'])->exists()) {
            throw ValidationException::withMessages(['concepto_id' => 'El concepto no es de este curso.']);
        }

        $campos = [
            'fecha' => $datos['fecha'],
            'descripcion' => $datos['descripcion'],
            'categoria' => ($datos['categoria'] ?? '') !== '' ? mb_substr(trim($datos['categoria']), 0, 60) : null,
            'proveedor' => ($datos['proveedor'] ?? '') !== '' ? $datos['proveedor'] : null,
            'monto_centavos' => $datos['monto_centavos'],
            'concepto_id' => $datos['concepto_id'] ?: null,
        ];

        if ($comprobante) {
            $archivo = ($this->guardarComprobante)($comprobante, $curso);
            if ($gasto) {
                GuardarComprobante::borrar($gasto->comprobante_path);
            }
            $campos['comprobante_path'] = $archivo['path'];
            $campos['comprobante_mime'] = $archivo['mime'];
        }

        if ($gasto) {
            $gasto->update($campos);

            return $gasto;
        }

        return Gasto::create($campos + [
            'escuela_id' => $curso->escuela_id,
            'curso_id' => $curso->id,
            'registrado_por' => $user->id,
        ]);
    }
}
