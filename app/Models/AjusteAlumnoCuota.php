<?php

namespace App\Models;

use App\Enums\TipoAjuste;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Excepción de un alumno en una cuota puntual: exento, o con un monto propio. Pisa a la del concepto. */
class AjusteAlumnoCuota extends Model
{
    protected $table = 'ajustes_alumno_cuota';

    protected $fillable = ['cuota_id', 'alumno_id', 'tipo', 'monto_centavos', 'motivo'];

    protected function casts(): array
    {
        return ['tipo' => TipoAjuste::class, 'monto_centavos' => 'integer'];
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(CuotaConcepto::class, 'cuota_id');
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class);
    }
}
