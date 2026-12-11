<?php

namespace App\Models;

use App\Enums\TipoImagen;
use App\Models\Concerns\PerteneceAEscuela;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 *  escuela_id null           => imagen global (temas base)
 *  escuela_id X, user_id null => compartida en la escuela
 *  escuela_id X, user_id Y    => biblioteca de la maestra
 */
class Imagen extends Model
{
    use HasFactory, PerteneceAEscuela;

    public bool $incluyeGlobales = true;

    protected $table = 'imagenes';

    protected $fillable = [
        'escuela_id', 'user_id', 'nombre', 'tipo', 'path', 'mime',
        'ancho_px', 'alto_px', 'derechos_aceptados_at', 'copiada_de_id',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoImagen::class,
            'derechos_aceptados_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Imágenes que el usuario puede usar en un diseño. */
    public function scopeDisponiblesPara(Builder $q, User $user): Builder
    {
        return $q->where(function (Builder $q) use ($user) {
            $q->whereNull('escuela_id')
                ->orWhere(fn ($q) => $q->where('escuela_id', $user->escuela_id)->whereNull('user_id'))
                ->orWhere('user_id', $user->id);
        });
    }

    /** ¿Se puede usar esta imagen en un diseño de la escuela dada? */
    public function usableEnEscuela(?int $escuelaId): bool
    {
        return $this->escuela_id === null || $this->escuela_id === $escuelaId;
    }
}
