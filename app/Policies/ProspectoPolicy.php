<?php

namespace App\Policies;

use App\Models\Prospecto;
use App\Models\User;

/**
 * Admin: ve y edita todo. Vendedor: ve y edita sus prospectos y los que no tienen responsable.
 */
class ProspectoPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Prospecto $prospecto): bool
    {
        return $user->esAdmin()
            || $prospecto->responsable_id === null
            || $prospecto->responsable_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** Editar datos, registrar contactos, reprogramar, marcar perdido y reabrir. */
    public function update(User $user, Prospecto $prospecto): bool
    {
        return $this->view($user, $prospecto);
    }

    /** Elegir o cambiar el responsable de un prospecto. */
    public function asignar(User $user): bool
    {
        return $user->esAdmin();
    }

    public function delete(User $user, Prospecto $prospecto): bool
    {
        return $user->esAdmin();
    }
}
