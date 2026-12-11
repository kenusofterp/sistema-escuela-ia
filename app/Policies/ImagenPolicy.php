<?php

namespace App\Policies;

use App\Models\Imagen;
use App\Models\User;

class ImagenPolicy
{
    public function before(User $user): ?bool
    {
        return $user->esSuperadmin() ? true : null;
    }

    /** Globales, compartidas en su escuela o propias. */
    public function view(User $user, Imagen $imagen): bool
    {
        if ($imagen->escuela_id === null) {
            return true;
        }

        return $imagen->escuela_id === $user->escuela_id
            && ($imagen->user_id === null || $imagen->user_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->esDirectivo() || $user->esMaestra();
    }

    /** Borrar: la dueña, o el directivo si es compartida de la escuela. */
    public function delete(User $user, Imagen $imagen): bool
    {
        if ($imagen->escuela_id !== $user->escuela_id) {
            return false;
        }

        return $imagen->user_id === $user->id || ($imagen->user_id === null && $user->esDirectivo());
    }
}
