<?php

namespace App\Policies;

use App\Models\RegleClassement;
use App\Models\User;

class RegleClassementPolicy
{
    // Permet aux profils autorisés de consulter, gérer et réanalyser les règles de classement.
    public function viewAny(User $user): bool
    {
        return $user->hasPrivilege('regles_classement.voir') || $user->hasPrivilege('regles_classement.gerer');
    }

    public function create(User $user): bool
    {
        return $user->hasPrivilege('regles_classement.gerer');
    }

    public function update(User $user, RegleClassement $regle): bool
    {
        return $user->hasPrivilege('regles_classement.gerer');
    }

    public function delete(User $user, RegleClassement $regle): bool
    {
        return $user->hasPrivilege('regles_classement.gerer');
    }

    public function reanalyser(User $user): bool
    {
        return $user->hasPrivilege('regles_classement.reanalyser');
    }
}
