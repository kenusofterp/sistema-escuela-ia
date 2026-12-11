<?php

namespace App\Models;

use App\Enums\Rol;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'escuela_id',
        'name',
        'nombre_visible',
        'email',
        'password',
        'rol',
        'activo',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'rol' => Rol::class,
            'activo' => 'boolean',
        ];
    }

    /** La escuela en la que está trabajando ahora (la elige en el menú si tiene varias). */
    public function escuela(): BelongsTo
    {
        return $this->belongsTo(Escuela::class);
    }

    /** Todas las escuelas donde trabaja, con su rol en cada una. */
    public function escuelas(): BelongsToMany
    {
        return $this->belongsToMany(Escuela::class)->withPivot('rol', 'activo')->withTimestamps();
    }

    /** Escuelas activas donde tiene acceso activo. */
    public function escuelasDisponibles(): BelongsToMany
    {
        return $this->escuelas()->wherePivot('activo', true)->where('escuelas.activa', true)->orderBy('escuelas.nombre');
    }

    /**
     * Suma a la persona a una escuela con un rol (o le cambia el rol y la
     * reactiva si ya estaba). Si no estaba trabajando en ninguna, pasa a esta.
     */
    public function sumarAEscuela(Escuela $escuela, Rol $rol): void
    {
        $this->escuelas()->syncWithoutDetaching([$escuela->id => ['rol' => $rol->value, 'activo' => true]]);

        if (! $this->escuela_id || $this->escuela_id === $escuela->id) {
            $this->forceFill(['escuela_id' => $escuela->id, 'rol' => $rol])->save();
        }
    }

    /** Cambia su rol en una escuela (y el rol activo, si está trabajando ahí). */
    public function cambiarRolEn(Escuela $escuela, Rol $rol): void
    {
        $this->escuelas()->updateExistingPivot($escuela->id, ['rol' => $rol->value]);
        if ($this->escuela_id === $escuela->id) {
            $this->forceFill(['rol' => $rol])->save();
        }
    }

    /** Pasa a trabajar en otra de sus escuelas: cambia la escuela y el rol activos. */
    public function cambiarEscuela(int $escuelaId): bool
    {
        $escuela = $this->escuelasDisponibles()->where('escuelas.id', $escuelaId)->first();
        if (! $escuela) {
            return false;
        }
        $this->forceFill(['escuela_id' => $escuela->id, 'rol' => Rol::from($escuela->pivot->rol)])->save();

        return true;
    }

    /** ¿Tiene acceso activo a la escuela en la que está parada? */
    public function accesoVigente(): bool
    {
        return $this->escuela_id !== null
            && $this->escuelasDisponibles()->where('escuelas.id', $this->escuela_id)->exists();
    }

    public function cursos(): HasMany
    {
        return $this->hasMany(Curso::class);
    }

    public function esSuperadmin(): bool
    {
        return $this->rol === Rol::Superadmin;
    }

    public function esDirectivo(): bool
    {
        return $this->rol === Rol::Directivo;
    }

    public function esMaestra(): bool
    {
        return $this->rol === Rol::Maestra;
    }

    public function tieneRol(Rol|string ...$roles): bool
    {
        foreach ($roles as $rol) {
            if ($this->rol === ($rol instanceof Rol ? $rol : Rol::from($rol))) {
                return true;
            }
        }

        return false;
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }
}
