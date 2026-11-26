<?php

namespace App\Policies;

use App\Models\User;

// Contrôle l'accès à la page d'administration des privilèges.
class PrivilegePolicy
{
    // Garde un accès à l'administrateur pour qu'il ne puisse pas se verrouiller en retirant son propre privilège.
    public function gerer(User $user): bool
    {
        return $user->profil?->nom === 'Administrateur' || $user->hasPrivilege('privileges.gerer');
    }

    // Ajoute à la gestion des utilisateurs le privilège de gérer les privilèges pour créer un compte ou changer ses droits.
    public function creerProfil(User $user): bool
    {
        return $user->profil?->nom === 'Administrateur'
            || ($user->hasPrivilege('privileges.gerer') && $user->hasPrivilege('profils.creer'));
    }

    public function gererUtilisateurs(User $user): bool
    {
        return $this->gerer($user) || $user->hasPrivilege('utilisateurs.gerer');
    }
}
