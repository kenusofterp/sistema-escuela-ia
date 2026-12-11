<?php

namespace App\Models;

use App\Enums\TipoAjuste;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Excepción de un alumno en un concepto: exento, o con un monto propio por cuota. */
class AjusteAlumnoConcepto extends Model
{
    protected $table = 'ajustes_alumno_concepto';

    protected $fillable = ['concepto_id', 'alumno_id', 'tipo', 'monto_centavos', 'motivo'];

    protected function casts(): array
    {
        return ['tipo' => TipoAjuste::class, 'monto_centavos' => 'integer'];
    }

    public function concepto(): BelongsTo
    {
        return $this->belongsTo(ConceptoCobro::class, 'concepto_id');
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class);
    }
}
