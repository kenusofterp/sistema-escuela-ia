<?php

namespace App\Services;

use App\Enums\Sexo;
use App\Enums\TipoGeneracion;
use App\Exceptions\GrillaExcedida;
use App\Models\Curso;
use Illuminate\Support\Collection;

/**
 * Decide qué hojas lleva un documento y en qué orden:
 * portadas de varones, portadas de mujeres, grupal de varones, grupal de mujeres.
 * Al final, la hoja extra de varones y la de mujeres (una sola por sexo, como
 * la grupal), si el diseño de ese sexo la tiene y hay alumnos de ese sexo.
 *
 * Cada hoja: ['tipo' => 'portada'|'extra'|'grupal', 'sexo' => Sexo, 'layout' => array,
 *             'alumno' => ?Alumno, 'alumnos' => Collection<Alumno>]
 */
class PlanificadorHojas
{
    public function __construct(private ResolutorTema $temas) {}

    /** @return Collection<int, array> */
    public function para(Curso $curso, TipoGeneracion $tipo, array $parametros = []): Collection
    {
        return match ($tipo) {
            TipoGeneracion::PortadaAlumno => $this->portadas($curso, $parametros['alumno_ids'] ?? [$parametros['alumno_id'] ?? 0]),
            TipoGeneracion::PortadasCurso, TipoGeneracion::ZipPorAlumno => $this->portadas($curso),
            TipoGeneracion::Grupales => $this->grupales($curso)->concat($this->extras($curso)),
            TipoGeneracion::Completo => $this->portadas($curso)->concat($this->grupales($curso))->concat($this->extras($curso)),
        };
    }

    /** @param list<int>|null $soloAlumnos */
    public function portadas(Curso $curso, ?array $soloAlumnos = null): Collection
    {
        $hojas = collect();
        foreach (Sexo::cases() as $sexo) {
            foreach ($curso->inscriptosOrdenados($sexo) as $inscripcion) {
                if ($soloAlumnos !== null && ! in_array($inscripcion->alumno_id, $soloAlumnos)) {
                    continue;
                }
                $hojas->push([
                    'tipo' => 'portada',
                    'sexo' => $sexo,
                    'layout' => $this->temas->paraInscripcion($inscripcion, $curso)->layout_portada,
                    'alumno' => $inscripcion->alumno,
                    'alumnos' => collect(),
                ]);
            }
        }

        return $hojas;
    }

    /** Una hoja por sexo (si hay alumnos de ese sexo). */
    public function grupales(Curso $curso): Collection
    {
        $this->validarGrupales($curso);

        return collect(Sexo::cases())
            ->map(fn (Sexo $sexo) => $this->grupal($curso, $sexo))
            ->filter(fn ($hoja) => $hoja['alumnos']->isNotEmpty())
            ->values();
    }

    public function grupal(Curso $curso, Sexo $sexo): array
    {
        return [
            'tipo' => 'grupal',
            'sexo' => $sexo,
            'layout' => $this->temas->delCurso($curso, $sexo)->layout_grupal,
            'alumno' => null,
            'alumnos' => $curso->inscriptosOrdenados($sexo)->pluck('alumno'),
        ];
    }

    /** Hojas extra: una por sexo, si su diseño la tiene y hay alumnos de ese sexo. */
    public function extras(Curso $curso): Collection
    {
        return collect(Sexo::cases())
            ->filter(fn (Sexo $sexo) => $this->temas->delCurso($curso, $sexo)->tieneExtra()
                && $curso->inscriptosOrdenados($sexo)->isNotEmpty())
            ->map(fn (Sexo $sexo) => $this->extra($curso, $sexo))
            ->values();
    }

    public function extra(Curso $curso, Sexo $sexo): array
    {
        return [
            'tipo' => 'extra',
            'sexo' => $sexo,
            'layout' => $this->temas->delCurso($curso, $sexo)->layout('extra'),
            'alumno' => null,
            'alumnos' => collect(),
        ];
    }

    /** @throws GrillaExcedida si algún sexo no entra en una hoja. */
    public function validarGrupales(Curso $curso): void
    {
        foreach ($this->excedidos($curso) as $sexo => $cantidad) {
            throw new GrillaExcedida($cantidad, GrillaLayout::maximo(), Sexo::from($sexo)->plural());
        }
    }

    /** @return array<string, int> sexo => cantidad, solo los que superan el máximo */
    public function excedidos(Curso $curso): array
    {
        $max = GrillaLayout::maximo();

        return $curso->inscripciones()
            ->join('alumnos', 'alumnos.id', '=', 'inscripciones.alumno_id')
            ->whereNull('alumnos.deleted_at')
            ->selectRaw('alumnos.sexo, count(*) as total')
            ->groupBy('alumnos.sexo')
            ->pluck('total', 'sexo')
            ->filter(fn ($total) => $total > $max)
            ->map(fn ($t) => (int) $t)
            ->all();
    }
}
