<?php

namespace App\Models;

use App\Enums\TipoGeneracion;
use App\Models\Concerns\PerteneceAEscuela;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Generacion extends Model
{
    use PerteneceAEscuela;

    protected $table = 'generaciones';

    protected $fillable = [
        'escuela_id', 'curso_id', 'user_id', 'anio_lectivo', 'tipo', 'parametros',
        'estado', 'progreso', 'error', 'pdf_path', 'cantidad_hojas',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoGeneracion::class,
            'parametros' => 'array',
            'anio_lectivo' => 'integer',
            'progreso' => 'integer',
            'cantidad_hojas' => 'integer',
        ];
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lista(): bool
    {
        return $this->estado === 'listo' && $this->pdf_path !== null;
    }
}
