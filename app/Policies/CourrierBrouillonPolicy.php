<?php

namespace App\Policies;

use App\Models\CourrierBrouillon;
use App\Models\User;

class CourrierBrouillonPolicy
{
    // Réserve un brouillon à l'agent qui l'a scanné ou à qui a le privilège de les utiliser tous.
    //
    // Ouvre aussi les brouillons du dossier surveillé, ressource du poste et non d'une personne.
    public function utiliser(User $user, CourrierBrouillon $brouillon): bool
    {
        return $user->hasPrivilege('brouillons.utiliser_tout')
            || $user->id === $brouillon->cree_par_id
            || ($brouillon->source === CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE && $user->hasPrivilege('courriers.creer'));
    }

    // Ne propose plus de téléchargement, le document se consultant en aperçu sécurisé.
}
