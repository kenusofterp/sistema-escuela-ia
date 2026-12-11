<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Lista de divisiones (A, B, Roja…), común a todas las escuelas. La carga el
 * administrador. El curso guarda el nombre como texto.
 */
class Division extends Model
{
    protected $table = 'divisiones';

    protected $fillable = ['nombre', 'orden'];

    protected function casts(): array
    {
        return ['orden' => 'integer'];
    }

    public function scopeOrdenadas(Builder $q): void
    {
        $q->orderBy('orden')->orderBy('nombre');
    }

    /** El nombre tal como está en la lista ("a" → "A"), o null si no está. */
    public static function normalizar(string $nombre): ?string
    {
        $nombre = mb_strtolower(trim($nombre));

        return self::query()->pluck('nombre')->first(fn (string $n) => mb_strtolower($n) === $nombre);
    }

    /**
     * Nombres para el desplegable; suma la división actual del curso si ya no
     * está en la lista (para poder editar cursos viejos sin perderla).
     *
     * @return list<string>
     */
    public static function opciones(?string $actual = null): array
    {
        $nombres = self::ordenadas()->pluck('nombre')->all();
        if ($actual !== null && $actual !== '' && ! in_array($actual, $nombres, true)) {
            $nombres[] = $actual;
        }

        return $nombres;
    }
}
