<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Escuela extends Model
{
    use HasFactory;

    protected $table = 'escuelas';

    protected $fillable = ['nombre', 'nombre_corto', 'localidad', 'logo_path', 'activa'];

    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    /** Directivos y maestras de la escuela (una persona puede estar en varias). */
    public function miembros(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('rol', 'activo')->withTimestamps();
    }

    public function maestras(): BelongsToMany
    {
        return $this->miembros()->wherePivot('rol', 'maestra');
    }

    public function cursos(): HasMany
    {
        return $this->hasMany(Curso::class);
    }

    public function alumnos(): HasMany
    {
        return $this->hasMany(Alumno::class);
    }

    public function temas(): HasMany
    {
        return $this->hasMany(Tema::class);
    }
}
