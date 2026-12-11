<?php

namespace App\Models;

use App\Enums\Sexo;
use App\Models\Concerns\PerteneceAEscuela;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un diseño del editor con tres variantes: portada individual, hoja grupal
 * y hoja extra (opcional: una sola por sexo, al final del PDF, como la grupal).
 *
 *  escuela_id null           => tema base global (lo publica el superadmin)
 *  escuela_id X, user_id null => tema compartido por la escuela
 *  escuela_id X, user_id Y    => diseño propio de una maestra
 */
class Tema extends Model
{
    use HasFactory, PerteneceAEscuela;

    public bool $incluyeGlobales = true;

    protected $table = 'temas';

    protected $fillable = [
        'escuela_id', 'user_id', 'nombre', 'para_sexo',
        'layout_portada', 'layout_grupal', 'layout_extra', 'borrador', 'version', 'activo',
    ];

    protected function casts(): array
    {
        return [
            'layout_portada' => 'array',
            'layout_grupal' => 'array',
            'layout_extra' => 'array',
            'borrador' => 'array',
            'para_sexo' => Sexo::class,
            'version' => 'integer',
            'activo' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function esGlobal(): bool
    {
        return $this->escuela_id === null;
    }

    public function esDeLaEscuela(): bool
    {
        return $this->escuela_id !== null && $this->user_id === null;
    }

    public const VARIANTES = ['portada', 'grupal', 'extra'];

    /** Columna donde se guarda cada variante. */
    public static function columnaLayout(string $variante): string
    {
        return match ($variante) {
            'grupal' => 'layout_grupal',
            'extra' => 'layout_extra',
            default => 'layout_portada',
        };
    }

    /**
     * La hoja extra sin diseño devuelve una hoja en blanco, para empezar a editarla.
     *
     * @param  'portada'|'grupal'|'extra'  $variante
     */
    public function layout(string $variante): array
    {
        return $this->{self::columnaLayout($variante)} ?? ['hoja' => ['fondo' => ['color' => '#ffffff']], 'elementos' => []];
    }

    /** ¿Lleva una hoja extra después de cada portada? */
    public function tieneExtra(): bool
    {
        return $this->layout_extra !== null;
    }

    /** Temas que el usuario puede usar: globales, de su escuela y los propios. */
    public function scopeDisponiblesPara(Builder $q, User $user): Builder
    {
        return $q->where('activo', true)->where(function (Builder $q) use ($user) {
            $q->whereNull('escuela_id')
                ->orWhere(fn ($q) => $q->where('escuela_id', $user->escuela_id)->whereNull('user_id'))
                ->orWhere('user_id', $user->id);
        });
    }

    public function scopeBaseParaSexo(Builder $q, Sexo $sexo): Builder
    {
        return $q->whereNull('escuela_id')->where('activo', true)
            ->orderByRaw('CASE WHEN para_sexo = ? THEN 0 ELSE 1 END', [$sexo->value])
            ->orderBy('id');
    }
}
