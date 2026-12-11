<?php

namespace App\Policies;

use App\Models\Alumno;
use App\Models\User;

class AlumnoPolicy
{
    public function before(User $user): ?bool
    {
        return $user->esSuperadmin() ? true : null;
    }

    /**
     * Ver/editar un alumno: el directivo de su escuela, o una maestra que lo
     * tenga en alguno de sus cursos (de cualquier año, para poder promoverlo).
     */
    public function update(User $user, Alumno $alumno): bool
    {
        if ($alumno->escuela_id !== $user->escuela_id) {
            return false;
        }

        if ($user->esDirectivo()) {
            return true;
        }

        return $user->esMaestra() && $alumno->inscripciones()
            ->whereHas('curso', fn ($q) => $q->where('user_id', $user->id))
            ->exists();
    }

    public function view(User $user, Alumno $alumno): bool
    {
        return $this->update($user, $alumno);
    }

    /** Fotos: solo la maestra del curso y el directivo de esa escuela. */
    public function verFoto(User $user, Alumno $alumno): bool
    {
        return $this->update($user, $alumno);
    }
}
