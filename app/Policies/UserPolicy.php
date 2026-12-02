<?php

namespace App\Policies;

use App\Models\User;

/** Solo el administrador gestiona usuarios. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->esAdmin();
    }

    public function create(User $user): bool
    {
        return $user->esAdmin();
    }

    public function update(User $user, User $modelo): bool
    {
        return $user->esAdmin();
    }

    /** El admin no puede eliminarse a sí mismo. */
    public function delete(User $user, User $modelo): bool
    {
        return $user->esAdmin() && $user->id !== $modelo->id;
    }
}
