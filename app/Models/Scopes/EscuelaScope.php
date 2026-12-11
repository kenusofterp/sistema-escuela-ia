<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Limita toda consulta a la escuela del usuario logueado.
 *
 * - Sin usuario resuelto (consola, colas, el propio login) no filtra: esos
 *   contextos deben acotar a mano.
 * - El superadmin ve todo.
 * - Los modelos con `$incluyeGlobales = true` (temas, imágenes) también ven
 *   las filas globales (escuela_id null) que publica el superadmin.
 * - Se usa Auth::hasUser() y no Auth::user() para no disparar la carga del
 *   usuario desde adentro del scope (User también lo usa: evitaría recursión).
 */
class EscuelaScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::hasUser()) {
            return;
        }

        $user = Auth::user();

        if ($user->esSuperadmin()) {
            return;
        }

        $columna = $model->qualifyColumn('escuela_id');

        if ($model->incluyeGlobales ?? false) {
            $builder->where(fn (Builder $q) => $q->where($columna, $user->escuela_id)->orWhereNull($columna));

            return;
        }

        $builder->where($columna, $user->escuela_id);
    }
}
