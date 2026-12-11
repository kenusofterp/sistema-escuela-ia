<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cada cuota de un concepto (una sola si es pago único; una por mes si es mensual). */
class CuotaConcepto extends Model
{
    protected $table = 'cuotas_concepto';

    protected $fillable = ['concepto_id', 'etiqueta', 'periodo', 'monto_centavos', 'vencimiento', 'orden'];

    protected function casts(): array
    {
        return [
            'periodo' => 'date',
            'vencimiento' => 'date',
            'monto_centavos' => 'integer',
            'orden' => 'integer',
        ];
    }

    public function concepto(): BelongsTo
    {
        return $this->belongsTo(ConceptoCobro::class, 'concepto_id');
    }

    public function imputaciones(): HasMany
    {
        return $this->hasMany(PagoImputacion::class, 'cuota_id');
    }

    public function vencida(?\DateTimeInterface $hoy = null): bool
    {
        return $this->vencimiento !== null && $this->vencimiento->lt(($hoy ? \Illuminate\Support\Carbon::instance($hoy) : now())->startOfDay());
    }
}
