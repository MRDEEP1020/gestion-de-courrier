<?php

namespace App\Policies;

use App\Models\DossierClassement;
use App\Models\User;

// Découvre automatiquement cette règle d'accès pour les dossiers de classement.
class DossierClassementPolicy
{
    // Garde la page des dossiers, le filtrage réel se faisant ensuite dossier par dossier.
    public function viewAny(User $user): bool
    {
        return $user->hasPrivilege('dossiers_classement.voir')
            || $user->hasPrivilege('dossiers_classement.creer')
            || $user->hasPrivilege('dossiers_classement.gerer_tout');
    }

    // Limite un dossier à son créateur, son responsable, ceux avec qui il est partagé et ceux qui gèrent tout.
    public function view(User $user, DossierClassement $dossier): bool
    {
        if ($user->hasPrivilege('dossiers_classement.gerer_tout')) {
            return true;
        }

        if ($user->id === $dossier->cree_par_id || $user->id === $dossier->responsable_id) {
            return true;
        }

        return $dossier->utilisateursAutorises()->where('users.id', $user->id)->exists();
    }

    // Exige de pouvoir voir le parent pour créer un sous-dossier.
    public function create(User $user, ?DossierClassement $parent = null): bool
    {
        if (! $user->hasPrivilege('dossiers_classement.creer') && ! $user->hasPrivilege('dossiers_classement.gerer_tout')) {
            return false;
        }

        return $parent === null || $user->hasPrivilege('dossiers_classement.gerer_tout') || $this->view($user, $parent);
    }

    // Permet de renommer à qui gère tout ou a créé le dossier.
    public function update(User $user, DossierClassement $dossier): bool
    {
        return $this->actionSurSonDossier($user, $dossier, 'dossiers_classement.modifier');
    }

    private function actionSurSonDossier(User $user, DossierClassement $dossier, string $privilege): bool
    {
        return $user->hasPrivilege('dossiers_classement.gerer_tout')
            || ($user->hasPrivilege($privilege) && $user->id === $dossier->cree_par_id);
    }

    // Autorise le déplacement comme une modification, le nouveau parent devant être visible.
    public function deplacer(User $user, DossierClassement $dossier, ?DossierClassement $nouveauParent = null): bool
    {
        if (! $this->update($user, $dossier)) {
            return false;
        }

        return $nouveauParent === null || $user->hasPrivilege('dossiers_classement.gerer_tout') || $this->view($user, $nouveauParent);
    }

    // Permet de partager comme de modifier, jamais à un simple bénéficiaire.
    public function partager(User $user, DossierClassement $dossier): bool
    {
        return $this->actionSurSonDossier($user, $dossier, 'dossiers_classement.partager');
    }

    // Permet de supprimer comme de modifier, le refus d'un dossier non vide se faisant dans le composant.
    public function delete(User $user, DossierClassement $dossier): bool
    {
        return $this->actionSurSonDossier($user, $dossier, 'dossiers_classement.supprimer');
    }
}
