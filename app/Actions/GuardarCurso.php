<?php

namespace App\Actions;

use App\Enums\Rol;
use App\Enums\Turno;
use App\Models\Curso;
use App\Models\Division;
use App\Models\Escuela;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Alta o edición de un curso de una escuela, con la maestra a cargo (tiene
 * que ser maestra activa de esa escuela). Lo usan la dirección y el administrador.
 * El grado y la división se eligen de las listas que carga el administrador.
 */
class GuardarCurso
{
    public function __invoke(Escuela $escuela, int $anio, array $input, ?Curso $curso = null): Curso
    {
        $datos = Validator::make($input, [
            'grado_id' => ['required', 'integer', Rule::exists('grados', 'id')],
            'division' => ['required', 'string', 'max:10', self::reglaDivision($curso?->division)],
            'turno' => ['required', Rule::enum(Turno::class)],
            'user_id' => ['nullable', Rule::exists('escuela_user', 'user_id')
                ->where('escuela_id', $escuela->id)->where('rol', Rol::Maestra->value)->where('activo', true)],
        ], [], ['grado_id' => 'grado', 'user_id' => 'maestra'])->validate();

        $datos['division'] = self::divisionNormalizada($datos['division'], $curso?->division);
        $datos['user_id'] = ($datos['user_id'] ?? null) ?: null;
        $anio = $curso?->anio_lectivo ?? $anio;

        $duplicado = Curso::withoutGlobalScopes()->where('escuela_id', $escuela->id)->where('anio_lectivo', $anio)
            ->where('grado_id', $datos['grado_id'])->where('division', $datos['division'])->where('turno', $datos['turno'])
            ->when($curso, fn ($q) => $q->whereKeyNot($curso->id))
            ->exists();
        if ($duplicado) {
            throw ValidationException::withMessages(['division' => 'Ya existe ese curso en este año y turno.']);
        }

        if ($curso) {
            abort_unless($curso->escuela_id === $escuela->id, 404);
            $curso->update($datos);

            return $curso;
        }

        return Curso::create($datos + ['anio_lectivo' => $anio, 'escuela_id' => $escuela->id]);
    }

    /** La división tiene que estar en la lista (o ser la que el curso ya tenía). */
    public static function reglaDivision(?string $actual = null): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($actual) {
            if (is_string($valor) && self::divisionNormalizada($valor, $actual) === null) {
                $fallar('Elegí una división de la lista.');
            }
        };
    }

    public static function divisionNormalizada(string $valor, ?string $actual = null): ?string
    {
        if ($actual !== null && trim($valor) === $actual) {
            return $actual;
        }

        return Division::normalizar($valor);
    }
}
