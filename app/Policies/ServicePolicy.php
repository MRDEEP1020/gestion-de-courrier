<?php

namespace App\Policies;

use App\Models\Service;
use App\Models\User;

// Permet à l'administrateur de gérer la liste des services sans intervention d'un développeur.
class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPrivilege('services.gerer');
    }

    // Accepte un parent, comme pour les dossiers, le privilège restant global.
    public function create(User $user, ?Service $parent = null): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Service $service): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Service $service): bool
    {
        return $this->viewAny($user);
    }
}
