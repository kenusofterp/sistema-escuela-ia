<?php

namespace App\Actions;

use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use Illuminate\Validation\ValidationException;

class InscribirAlumno
{
    /**
     * Inscribe al alumno en el curso para el año lectivo del curso.
     * Si la maestra ya reordenó a mano, el nuevo va al final; si no, queda en
     * orden alfabético (orden 0).
     */
    public function __invoke(Curso $curso, Alumno $alumno): Inscripcion
    {
        $existente = Inscripcion::where('alumno_id', $alumno->id)
            ->where('anio_lectivo', $curso->anio_lectivo)
            ->with('curso')
            ->first();

        if ($existente) {
            if ($existente->curso_id === $curso->id) {
                return $existente;
            }
            throw ValidationException::withMessages([
                'alumno' => "{$alumno->apellidoNombre()} ya está inscripto en {$existente->curso->nombreCompleto()} en {$curso->anio_lectivo}.",
            ]);
        }

        $maxOrden = (int) $curso->inscripciones()
            ->whereHas('alumno', fn ($q) => $q->where('sexo', $alumno->sexo))
            ->max('orden');

        return Inscripcion::create([
            'curso_id' => $curso->id,
            'alumno_id' => $alumno->id,
            'anio_lectivo' => $curso->anio_lectivo,
            'orden' => $maxOrden > 0 ? $maxOrden + 1 : 0,
        ]);
    }
}
