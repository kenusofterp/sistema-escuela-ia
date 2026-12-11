<?php

namespace App\Actions;

use App\Actions\Cobros\CopiarConceptosQueSeRepiten;
use App\Enums\Sexo;
use App\Enums\Turno;
use App\Models\Curso;
use App\Models\Grado;
use App\Models\Inscripcion;
use App\Models\Tema;
use App\Models\User;
use App\Services\ResolutorTema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambio de año: crea el curso del año siguiente con los mismos alumnos (en
 * el mismo orden y con sus diseños puntuales) y una copia de los diseños del
 * curso, y los conceptos de cobro que se repiten todos los años. Los que
 * repiten se inscriben en el mismo grado del año siguiente (en el curso de la
 * misma división y turno, que se crea si no existe). El curso de origen no se
 * modifica: su historial sigue disponible.
 */
class PromoverCurso
{
    public function __construct(
        private ClonarTema $clonar,
        private ResolutorTema $resolutor,
        private CopiarConceptosQueSeRepiten $copiarCobros,
        private InscribirAlumno $inscribir,
    ) {}

    /** Curso del año siguiente donde quedan los que repiten: mismo grado, división y turno (null si todavía no existe). */
    public static function cursoDeRepitentes(Curso $origen, int $anio): ?Curso
    {
        return Curso::where('escuela_id', $origen->escuela_id)->where('anio_lectivo', $anio)
            ->where('grado_id', $origen->grado_id)->where('division', $origen->division)->where('turno', $origen->turno)
            ->first();
    }

    /**
     * @param  array{anio_lectivo:int, grado_id:int, division:string, turno:string, user_id:?int}  $datos
     * @param  list<int>  $excluir  alumnos que no pasan (repiten o se fueron)
     * @param  list<int>  $repiten  de los excluidos, los que repiten: quedan en el mismo grado el año siguiente
     * @param  int|null  $maestraRepiten  maestra del curso de los que repiten, si hay que crearlo
     */
    public function __invoke(Curso $origen, array $datos, User $quien, array $excluir = [], bool $copiarDisenos = true, bool $copiarCobros = true, array $repiten = [], ?int $maestraRepiten = null): Curso
    {
        $datos['division'] = GuardarCurso::divisionNormalizada($datos['division'], $origen->division) ?? trim($datos['division']);
        $turno = Turno::from($datos['turno']);

        $existe = Curso::where('escuela_id', $origen->escuela_id)->where('anio_lectivo', $datos['anio_lectivo'])
            ->where('grado_id', $datos['grado_id'])->where('division', $datos['division'])->where('turno', $turno)->exists();
        if ($existe) {
            throw ValidationException::withMessages(['division' => 'Ya existe '.Grado::findOrFail($datos['grado_id'])->nombre." {$datos['division']} turno {$turno->etiqueta()} en {$datos['anio_lectivo']}."]);
        }

        $inscriptos = $origen->inscriptosOrdenados();
        $pasan = $inscriptos->reject(fn (Inscripcion $i) => in_array($i->alumno_id, $excluir, true));
        $repitentes = $inscriptos->filter(fn (Inscripcion $i) => in_array($i->alumno_id, $excluir, true) && in_array($i->alumno_id, $repiten, true));

        $ocupados = Inscripcion::with('alumno', 'curso')->where('anio_lectivo', $datos['anio_lectivo'])
            ->whereIn('alumno_id', $pasan->merge($repitentes)->pluck('alumno_id'))->get();
        if ($ocupados->isNotEmpty()) {
            throw ValidationException::withMessages(['alumnos' => $ocupados->map(
                fn ($i) => "{$i->alumno->apellidoNombre()} ya está en {$i->curso->nombreCompleto()}."
            )->all()]);
        }

        return DB::transaction(function () use ($origen, $datos, $turno, $quien, $pasan, $repitentes, $maestraRepiten, $copiarDisenos, $copiarCobros) {
            $nuevo = Curso::create([
                'escuela_id' => $origen->escuela_id,
                'user_id' => $datos['user_id'] ?? null,
                'anio_lectivo' => $datos['anio_lectivo'],
                'grado_id' => $datos['grado_id'],
                'division' => $datos['division'],
                'turno' => $turno,
            ]);

            if ($copiarDisenos) {
                // Los diseños nuevos son de la maestra del curso nuevo (o de quien promueve).
                $duenio = $nuevo->maestra ?? $quien;
                foreach (Sexo::cases() as $sexo) {
                    $tema = $this->resolutor->delCurso($origen, $sexo);
                    if ($tema->exists && $tema->escuela_id !== null) {
                        $copia = ($this->clonar)($tema, $duenio, $this->nombre($tema, $nuevo, $sexo), escuelaId: $nuevo->escuela_id);
                        $nuevo->{$nuevo->columnaTema($sexo)} = $copia->id;
                    } elseif ($tema->exists) {
                        $nuevo->{$nuevo->columnaTema($sexo)} = $tema->id; // tema base global: se comparte, no se copia
                    }
                }
                $nuevo->save();
            }

            foreach ($pasan as $ins) {
                Inscripcion::create([
                    'curso_id' => $nuevo->id,
                    'alumno_id' => $ins->alumno_id,
                    'anio_lectivo' => $nuevo->anio_lectivo,
                    'tema_id' => $ins->tema_id,
                    'orden' => $ins->orden,
                ]);
            }

            // La cooperadora y los demás conceptos que se cobran todos los años pasan al curso nuevo.
            if ($copiarCobros) {
                ($this->copiarCobros)($origen, $nuevo);
            }

            if ($repitentes->isNotEmpty()) {
                $destino = self::cursoDeRepitentes($origen, $nuevo->anio_lectivo);
                if (! $destino) {
                    $destino = Curso::create([
                        'escuela_id' => $origen->escuela_id,
                        'user_id' => $maestraRepiten,
                        'anio_lectivo' => $nuevo->anio_lectivo,
                        'grado_id' => $origen->grado_id,
                        'division' => $origen->division,
                        'turno' => $origen->turno,
                    ]);
                    if ($copiarCobros) {
                        ($this->copiarCobros)($origen, $destino);
                    }
                }
                foreach ($repitentes as $ins) {
                    ($this->inscribir)($destino, $ins->alumno);
                }
            }

            return $nuevo;
        });
    }

    private function nombre(Tema $tema, Curso $nuevo, Sexo $sexo): string
    {
        // "Espacio · 1° A Varones" → "Espacio · 2° A Varones 2027"
        $base = trim(explode(' · ', $tema->nombre)[0]);

        return "{$base} · {$nuevo->nombre()} {$sexo->plural()} {$nuevo->anio_lectivo}";
    }
}
