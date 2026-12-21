<?php

declare(strict_types=1);

namespace App\Modules\Users\Policies;

use App\Models\User;

/**
 * Reglas por registro sobre usuarios. El permiso "users.edit" es necesario
 * pero no suficiente: solo un superadministrador puede gestionar a otro.
 * (El superadministrador evita esta política vía Gate::before; sus
 * invariantes se aplican en UserService.)
 */
class UserPolicy
{
    public function update(User $actor, User $target): bool
    {
        return $actor->can('users.edit') && $this->canManage($actor, $target);
    }

    public function toggleActive(User $actor, User $target): bool
    {
        return $actor->can('users.edit') && $this->canManage($actor, $target);
    }

    private function canManage(User $actor, User $target): bool
    {
        return ! $target->isSuperadmin() || $actor->isSuperadmin();
    }
}
