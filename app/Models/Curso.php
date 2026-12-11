<?php

namespace App\Models;

use App\Enums\Sexo;
use App\Enums\Turno;
use App\Models\Concerns\PerteneceAEscuela;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Curso extends Model
{
    use HasFactory, PerteneceAEscuela;

    protected $table = 'cursos';

    protected $fillable = [
        'escuela_id', 'user_id', 'anio_lectivo', 'grado_id', 'division', 'turno',
        'tema_varones_id', 'tema_mujeres_id', 'permite_copiar_disenos', 'archivado_at', 'cerrado_at', 'cerrado_por',
    ];

    protected function casts(): array
    {
        return [
            'anio_lectivo' => 'integer',
            'grado_id' => 'integer',
            'turno' => Turno::class,
            'permite_copiar_disenos' => 'boolean',
            'archivado_at' => 'datetime',
            'cerrado_at' => 'datetime',
        ];
    }

    /** Siempre se muestra junto con el curso ("1° A"). */
    protected $with = ['grado'];

    public function grado(): BelongsTo
    {
        return $this->belongsTo(Grado::class);
    }

    public function maestra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function inscripciones(): HasMany
    {
        return $this->hasMany(Inscripcion::class);
    }

    public function generaciones(): HasMany
    {
        return $this->hasMany(Generacion::class);
    }

    public function conceptosCobro(): HasMany
    {
        return $this->hasMany(ConceptoCobro::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }

    public function gastos(): HasMany
    {
        return $this->hasMany(Gasto::class);
    }

    public function temaVarones(): BelongsTo
    {
        return $this->belongsTo(Tema::class, 'tema_varones_id');
    }

    public function temaMujeres(): BelongsTo
    {
        return $this->belongsTo(Tema::class, 'tema_mujeres_id');
    }

    public function temaIdPara(Sexo $sexo): ?int
    {
        return $sexo === Sexo::Varon ? $this->tema_varones_id : $this->tema_mujeres_id;
    }

    public function columnaTema(Sexo $sexo): string
    {
        return $sexo === Sexo::Varon ? 'tema_varones_id' : 'tema_mujeres_id';
    }

    /**
     * Inscripciones con su alumno, en el orden de impresión:
     * por orden manual y, a igualdad, alfabético por apellido y nombre.
     *
     * @return Collection<int, Inscripcion>
     */
    public function inscriptosOrdenados(?Sexo $sexo = null): Collection
    {
        return $this->inscripciones()
            ->select('inscripciones.*')
            ->join('alumnos', 'alumnos.id', '=', 'inscripciones.alumno_id')
            ->whereNull('alumnos.deleted_at')
            ->when($sexo, fn ($q) => $q->where('alumnos.sexo', $sexo->value))
            ->orderBy('inscripciones.orden')
            ->orderBy('alumnos.apellido')
            ->orderBy('alumnos.nombre')
            ->with('alumno')
            ->get();
    }

    public function archivado(): bool
    {
        return $this->archivado_at !== null;
    }

    /** Año lectivo cerrado: el curso queda de solo lectura (se puede seguir viendo e imprimiendo). */
    public function cerrado(): bool
    {
        return $this->cerrado_at !== null;
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por');
    }

    /** "1° A" / "Jardín A" */
    public function nombre(): string
    {
        return "{$this->grado->nombre} {$this->division}";
    }

    /** "1° A — Mañana" */
    public function nombreCompleto(): string
    {
        return $this->nombre().' — '.$this->turno->etiqueta();
    }

    /** Por el orden de la lista de grados, después división y turno. */
    public function scopeOrdenados(Builder $q): Builder
    {
        return $q->orderBy(Grado::select('orden')->whereColumn('grados.id', 'cursos.grado_id'))
            ->orderBy('division')->orderBy('turno');
    }

    public function scopeDelAnio(Builder $q, int $anio): Builder
    {
        return $q->where('anio_lectivo', $anio);
    }

    /** Cursos que el usuario puede ver: el directivo todos los de su escuela (el scope ya filtra), la maestra los suyos. */
    public function scopeVisiblesPara(Builder $q, User $user): Builder
    {
        return $user->esMaestra() ? $q->where('user_id', $user->id) : $q;
    }

    /** Cursos de los que puede copiar los diseños: los que ve y los que otra maestra de su escuela habilitó. */
    public function scopeDisenosCopiablesPara(Builder $q, User $user): Builder
    {
        return $q->where(fn (Builder $q) => $q->visiblesPara($user)
            ->orWhere(fn (Builder $q) => $q->where('escuela_id', $user->escuela_id)->where('permite_copiar_disenos', true)));
    }
}
