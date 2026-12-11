<?php

namespace App\Actions\Cobros;

use App\Models\ConceptoCobro;
use App\Models\Curso;
use Illuminate\Support\Collection;

/**
 * Pasa al curso del año siguiente los conceptos que se cobran todos los años (cooperadora...):
 * los copia con sus cuotas y corre las fechas. No copia pagos ni excepciones.
 * Si el curso nuevo ya tiene un concepto con el mismo nombre, ese no se copia.
 */
class CopiarConceptosQueSeRepiten
{
    public function __construct(private DuplicarConcepto $duplicar) {}

    /**
     * @param  list<int>|null  $soloIds  conceptos elegidos (null = todos los que se repiten)
     * @return Collection<int, ConceptoCobro> las copias creadas
     */
    public function __invoke(Curso $origen, Curso $destino, ?array $soloIds = null): Collection
    {
        $existentes = $destino->conceptosCobro()->pluck('nombre')->map(fn ($n) => mb_strtolower(trim($n)))->all();

        return self::candidatos($origen)
            ->when($soloIds !== null, fn ($c) => $c->whereIn('id', $soloIds))
            ->reject(fn (ConceptoCobro $c) => in_array(mb_strtolower(trim($c->nombre)), $existentes, true))
            ->map(fn (ConceptoCobro $c) => ($this->duplicar)($c->setRelation('curso', $origen), $destino))
            ->values();
    }

    /** Conceptos de un curso que se repiten todos los años (sin los archivados). @return Collection<int, ConceptoCobro> */
    public static function candidatos(Curso $curso): Collection
    {
        return $curso->conceptosCobro()->where('se_repite', true)->whereNull('archivado_at')->ordenados()->with('cuotas')->get();
    }
}
