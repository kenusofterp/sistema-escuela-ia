<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEscuela;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Gasto del curso, con su boleta. Si tiene concepto, sale de la caja de ese concepto. */
class Gasto extends Model
{
    use HasFactory, PerteneceAEscuela, SoftDeletes;

    protected $table = 'gastos';

    protected $fillable = [
        'escuela_id', 'curso_id', 'concepto_id', 'fecha', 'descripcion', 'categoria', 'proveedor',
        'monto_centavos', 'comprobante_path', 'comprobante_mime', 'registrado_por',
    ];

    protected function casts(): array
    {
        return ['fecha' => 'date', 'monto_centavos' => 'integer'];
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function concepto(): BelongsTo
    {
        return $this->belongsTo(ConceptoCobro::class, 'concepto_id')->withTrashed();
    }
}
