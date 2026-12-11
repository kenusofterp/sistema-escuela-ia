<?php

namespace App\Models;

use App\Enums\MedioPago;
use App\Models\Concerns\PerteneceAEscuela;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Lo que entregó una familia en una fecha; se reparte entre cuotas con las imputaciones. */
class Pago extends Model
{
    use HasFactory, PerteneceAEscuela, SoftDeletes;

    protected $table = 'pagos';

    protected $fillable = [
        'escuela_id', 'curso_id', 'alumno_id', 'fecha', 'medio', 'total_centavos',
        'comprobante_path', 'comprobante_mime', 'observacion', 'registrado_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'medio' => MedioPago::class,
            'total_centavos' => 'integer',
        ];
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class)->withTrashed();
    }

    public function imputaciones(): HasMany
    {
        return $this->hasMany(PagoImputacion::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
