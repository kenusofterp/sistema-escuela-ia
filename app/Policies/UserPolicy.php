<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function before(User $user): ?bool
    {
        return $user->esSuperadmin() ? true : null;
    }

    /** Listar e invitar al equipo de su escuela. */
    public function viewAny(User $user): bool
    {
        return $user->esDirectivo();
    }

    public function create(User $user): bool
    {
        return $user->esDirectivo();
    }

    /** Dar de baja o reactivar en SU escuela a alguien que pertenece a ella (no a sí mismo). */
    public function update(User $user, User $otro): bool
    {
        return $user->esDirectivo()
            && $otro->id !== $user->id
            && $otro->escuelas()->whereKey($user->escuela_id)->exists();
    }
}
