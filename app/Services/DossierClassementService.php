<?php

namespace App\Services;

use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\DossierClassement;
use App\Models\DossierClassementHistorique;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// Range un courrier dans un dossier de classement ou l'en retire, avec une trace dans l'historique, l'autorisation étant vérifiée par l'appelant.
class DossierClassementService
{
    public function classer(Courrier $courrier, DossierClassement $dossier, User $auteur): void
    {
        DB::transaction(function () use ($courrier, $dossier, $auteur) {
            $courrier->update(['dossier_classement_id' => $dossier->id]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'classement_dossier',
                'commentaire' => "Classé dans « {$dossier->nom} »",
            ]);

            DossierClassementHistorique::create([
                'dossier_classement_id' => $dossier->id,
                'auteur_id' => $auteur->id,
                'action' => 'courrier_ajoute',
                'commentaire' => $courrier->numero_reference,
            ]);
        });
    }

    public function retirer(Courrier $courrier, User $auteur): void
    {
        if ($courrier->dossier_classement_id === null) {
            return;
        }

        $ancienDossierId = $courrier->dossier_classement_id;

        DB::transaction(function () use ($courrier, $ancienDossierId, $auteur) {
            $courrier->update(['dossier_classement_id' => null]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'declassement_dossier',
                'commentaire' => null,
            ]);

            DossierClassementHistorique::create([
                'dossier_classement_id' => $ancienDossierId,
                'auteur_id' => $auteur->id,
                'action' => 'courrier_retire',
                'commentaire' => $courrier->numero_reference,
            ]);
        });
    }
}
