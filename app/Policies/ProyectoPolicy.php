<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Proyecto;
use App\Models\User;

class ProyectoPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Proyecto $proyecto): bool
    {
        return $proyecto->isAccessibleBy($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Proyecto $proyecto): bool
    {
        return $proyecto->isAccessibleBy($user);
    }

    public function delete(User $user, Proyecto $proyecto): bool
    {
        return $user->isAdmin() || $proyecto->created_by === $user->id;
    }

    public function manageMembers(User $user, Proyecto $proyecto): bool
    {
        return $user->isAdmin() || $proyecto->created_by === $user->id;
    }
}
