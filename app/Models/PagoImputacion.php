<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Parte de un pago aplicada a una cuota. */
class PagoImputacion extends Model
{
    protected $table = 'pago_imputaciones';

    protected $fillable = ['pago_id', 'cuota_id', 'monto_centavos'];

    protected function casts(): array
    {
        return ['monto_centavos' => 'integer'];
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class);
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(CuotaConcepto::class, 'cuota_id');
    }
}
