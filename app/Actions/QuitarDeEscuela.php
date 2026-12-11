<?php

namespace App\Actions;

use App\Models\Curso;
use App\Models\Escuela;
use App\Models\User;

/**
 * Saca a una persona de una escuela: deja de pertenecer, sus cursos abiertos
 * de esa escuela quedan sin maestra (los archivados conservan el historial) y,
 * si estaba trabajando ahí, pasa a otra de sus escuelas.
 */
class QuitarDeEscuela
{
    public function __invoke(User $user, Escuela $escuela): void
    {
        $user->escuelas()->detach($escuela->id);

        Curso::withoutGlobalScopes()
            ->where('escuela_id', $escuela->id)->where('user_id', $user->id)->whereNull('archivado_at')
            ->update(['user_id' => null]);

        if ($user->escuela_id === $escuela->id) {
            $otra = $user->escuelasDisponibles()->first();
            $otra ? $user->cambiarEscuela($otra->id) : $user->forceFill(['escuela_id' => null])->save();
        }
    }
}
