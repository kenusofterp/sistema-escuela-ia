<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lista de grados (Jardín, 1°, 2°…), común a todas las escuelas. La carga el administrador. */
class Grado extends Model
{
    protected $table = 'grados';

    protected $fillable = ['nombre', 'orden'];

    protected function casts(): array
    {
        return ['orden' => 'integer'];
    }

    public function cursos(): HasMany
    {
        return $this->hasMany(Curso::class);
    }

    public function scopeOrdenados(Builder $q): void
    {
        $q->orderBy('orden')->orderBy('nombre');
    }

    /** El grado que sigue en la lista (para pasar de año); si es el último, el mismo. */
    public function siguiente(): self
    {
        return self::where('orden', '>', $this->orden)->ordenados()->first() ?? $this;
    }
}
