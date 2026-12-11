<?php

namespace App\Services;

use App\Enums\Sexo;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Tema;

/**
 * Qué diseño usa cada hoja:
 *  1. el asignado al alumno puntual (inscripciones.tema_id)
 *  2. el del curso para su sexo (cursos.tema_varones_id / tema_mujeres_id)
 *  3. el tema base global sugerido para ese sexo
 *  4. un layout mínimo de emergencia
 */
class ResolutorTema
{
    /** @var array<int, Tema|null> */
    private array $cache = [];

    public function paraInscripcion(Inscripcion $inscripcion, Curso $curso): Tema
    {
        if ($inscripcion->tema_id && ($tema = $this->buscar($inscripcion->tema_id, $curso))) {
            return $tema;
        }

        return $this->delCurso($curso, $inscripcion->alumno->sexo);
    }

    public function delCurso(Curso $curso, Sexo $sexo): Tema
    {
        $id = $curso->temaIdPara($sexo);
        if ($id && ($tema = $this->buscar($id, $curso))) {
            return $tema;
        }

        return $this->base($sexo);
    }

    public function base(Sexo $sexo): Tema
    {
        return Tema::withoutGlobalScopes()->baseParaSexo($sexo)->first() ?? $this->emergencia($sexo);
    }

    /** Solo temas globales o de la escuela del curso. */
    private function buscar(int $id, Curso $curso): ?Tema
    {
        if (! array_key_exists($id, $this->cache)) {
            $this->cache[$id] = Tema::withoutGlobalScopes()->find($id);
        }
        $tema = $this->cache[$id];

        return $tema && ($tema->escuela_id === null || $tema->escuela_id === $curso->escuela_id) ? $tema : null;
    }

    private function emergencia(Sexo $sexo): Tema
    {
        return new Tema([
            'nombre' => 'Básico',
            'layout_portada' => LayoutsBase::basicoPortada(),
            'layout_grupal' => LayoutsBase::basicoGrupal($sexo),
        ]);
    }
}
