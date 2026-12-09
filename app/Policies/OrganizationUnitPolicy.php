<?php

namespace App\Policies;

use App\Models\OrganizationUnit;
use App\Models\User;

// Découvre automatiquement cette règle d'accès pour les entités de l'organigramme.
//
// Laisse le privilège de gestion de la structure couvrir toutes les actions, des clés séparées permettant une délégation plus fine.
class OrganizationUnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPrivilege('organisation.view');
    }

    public function view(User $user, OrganizationUnit $unite): bool
    {
        return $this->viewAny($user);
    }

    // Exige de pouvoir voir le parent pour créer un enfant, le nœud racine n'en ayant pas.
    public function create(User $user, ?OrganizationUnit $parent = null): bool
    {
        if (! $user->hasPrivilege('organisation.create') && ! $user->hasPrivilege('organisation.manage_structure')) {
            return false;
        }

        return $parent === null || $this->view($user, $parent);
    }

    public function update(User $user, OrganizationUnit $unite): bool
    {
        return $user->hasPrivilege('organisation.update') || $user->hasPrivilege('organisation.manage_structure');
    }

    // Autorise le déplacement comme une modification, avec la visibilité de la nouvelle destination.
    public function deplacer(User $user, OrganizationUnit $unite, ?OrganizationUnit $nouveauParent = null): bool
    {
        if (! $this->update($user, $unite)) {
            return false;
        }

        return $nouveauParent === null || $this->view($user, $nouveauParent);
    }

    // Ne supprime jamais une entité, elle se désactive ou se réactive.
    public function deactivate(User $user, OrganizationUnit $unite): bool
    {
        return $user->hasPrivilege('organisation.deactivate') || $user->hasPrivilege('organisation.manage_structure');
    }

    // Gère le rattachement des utilisateurs à l'entité et leur rôle.
    public function manageUsers(User $user, OrganizationUnit $unite): bool
    {
        return $user->hasPrivilege('organisation.manage_users') || $user->hasPrivilege('organisation.manage_structure');
    }

    // Désigne le représentant du chef absent, seulement pour une entité qui reçoit des courriers (reliée à un service réel).
    public function gererRepresentants(User $user, OrganizationUnit $unite): bool
    {
        return $unite->service_id !== null
            && ($user->hasPrivilege('organisation.representants') || $user->hasPrivilege('organisation.manage_structure'));
    }
}
