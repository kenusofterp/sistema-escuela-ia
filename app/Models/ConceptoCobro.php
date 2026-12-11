<?php

namespace App\Models;

use App\Enums\TipoConcepto;
use App\Models\Concerns\PerteneceAEscuela;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Algo que se cobra en un curso: cooperadora, carpeta, salida a la granja... */
class ConceptoCobro extends Model
{
    use HasFactory, PerteneceAEscuela, SoftDeletes;

    protected $table = 'conceptos_cobro';

    protected $fillable = [
        'escuela_id', 'curso_id', 'nombre', 'descripcion', 'tipo', 'se_repite', 'monto_centavos', 'color', 'orden', 'archivado_at',
    ];

    /** Colores disponibles para distinguir los conceptos. */
    public const COLORES = ['sky', 'emerald', 'amber', 'rose', 'violet', 'orange', 'teal', 'zinc'];

    /** Hex de cada color (el 500 de Tailwind). */
    public const HEX = [
        'sky' => '#0ea5e9', 'emerald' => '#10b981', 'amber' => '#f59e0b', 'rose' => '#f43f5e',
        'violet' => '#8b5cf6', 'orange' => '#f97316', 'teal' => '#14b8a6', 'zinc' => '#71717a',
    ];

    public function hex(): string
    {
        return self::HEX[$this->color] ?? self::HEX['sky'];
    }

    protected function casts(): array
    {
        return [
            'tipo' => TipoConcepto::class,
            'se_repite' => 'boolean',
            'monto_centavos' => 'integer',
            'orden' => 'integer',
            'archivado_at' => 'datetime',
        ];
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(CuotaConcepto::class, 'concepto_id')->orderBy('orden')->orderBy('id');
    }

    public function ajustes(): HasMany
    {
        return $this->hasMany(AjusteAlumnoConcepto::class, 'concepto_id');
    }

    public function gastos(): HasMany
    {
        return $this->hasMany(Gasto::class, 'concepto_id');
    }

    public function archivado(): bool
    {
        return $this->archivado_at !== null;
    }

    public function scopeActivos(Builder $q): Builder
    {
        return $q->whereNull('archivado_at');
    }

    public function scopeOrdenados(Builder $q): Builder
    {
        return $q->orderBy('orden')->orderBy('id');
    }
}
