<?php

namespace App\Policies;

use App\Models\Tema;
use App\Models\User;

class TemaPolicy
{
    public function before(User $user): ?bool
    {
        return $user->esSuperadmin() ? true : null;
    }

    /** Usar o ver: globales, de su escuela o propios (el directivo ve todos los de su escuela). */
    public function view(User $user, Tema $tema): bool
    {
        if ($tema->escuela_id === null) {
            return true;
        }
        if ($tema->escuela_id !== $user->escuela_id) {
            return false;
        }

        return $user->esDirectivo() || $tema->user_id === null || $tema->user_id === $user->id;
    }

    /** Editar: la dueña, o el directivo cualquiera de su escuela. Los globales, solo el superadmin. */
    public function update(User $user, Tema $tema): bool
    {
        if ($tema->escuela_id === null || $tema->escuela_id !== $user->escuela_id) {
            return false;
        }

        return $tema->user_id === $user->id || $user->esDirectivo();
    }

    public function delete(User $user, Tema $tema): bool
    {
        return $this->update($user, $tema);
    }

    /** Compartir con la escuela (clonarlo como tema de la escuela): el directivo. */
    public function compartir(User $user, Tema $tema): bool
    {
        return $user->esDirectivo() && $this->view($user, $tema);
    }
}
