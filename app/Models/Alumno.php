<?php

namespace App\Models;

use App\Enums\Sexo;
use App\Models\Concerns\PerteneceAEscuela;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Alumno extends Model
{
    use HasFactory, PerteneceAEscuela, SoftDeletes;

    protected $table = 'alumnos';

    protected $fillable = [
        'escuela_id', 'apellido', 'nombre', 'nombre_grilla', 'sexo',
        'foto_path', 'foto_original_path', 'foto_recorte', 'autorizacion_foto_at', 'autorizacion_foto_user_id',
    ];

    protected function casts(): array
    {
        return [
            'sexo' => Sexo::class,
            'autorizacion_foto_at' => 'datetime',
            'foto_recorte' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Alumno $a) {
            $a->apellido = Str::squish($a->apellido);
            $a->nombre = Str::squish($a->nombre);
            $a->nombre_grilla = Str::squish((string) $a->nombre_grilla) ?: null;
        });
    }

    /** Quién marcó la autorización de la familia para usar la foto. */
    public function autorizoFoto(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autorizacion_foto_user_id')->withoutGlobalScopes();
    }

    public function inscripciones(): HasMany
    {
        return $this->hasMany(Inscripcion::class);
    }

    /** Nombre para la grilla: el elegido o, por defecto, el primer nombre. */
    public function nombreGrilla(): string
    {
        return $this->nombre_grilla ?: Str::before($this->nombre.' ', ' ');
    }

    public function apellidoNombre(): string
    {
        return "{$this->apellido}, {$this->nombre}";
    }

    /** Clave para emparejar archivos "apellido_nombre.jpg" de un ZIP. */
    public function claveArchivo(): string
    {
        return Str::slug($this->apellido.' '.$this->nombre, '_');
    }
}
