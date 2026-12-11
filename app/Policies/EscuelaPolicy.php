<?php

namespace App\Policies;

use App\Models\Escuela;
use App\Models\User;

class EscuelaPolicy
{
    public function before(User $user): ?bool
    {
        return $user->esSuperadmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function view(User $user, Escuela $escuela): bool
    {
        return $user->escuela_id === $escuela->id;
    }

    public function update(User $user, Escuela $escuela): bool
    {
        return $user->esDirectivo() && $user->escuela_id === $escuela->id;
    }

    public function delete(User $user, Escuela $escuela): bool
    {
        return false;
    }
}
