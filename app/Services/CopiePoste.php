<?php

namespace App\Services;

use App\Models\Courrier;
use App\Models\DossierClassement;
use App\Models\PieceJointe;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

// Dit au navigateur quels dossiers et quels fichiers tenir à jour sur l'ordinateur d'une personne (demande du
// 2026-12-02). Limite volontaire : seulement les fichiers qu'ELLE a ajoutés et qu'elle peut toujours consulter ;
// personne ne récupère ainsi le document d'un collègue (« aucun téléchargement », 2026-11-09).
class CopiePoste
{
    public function __construct(private SauvegardeLocale $rangement) {}

    /** @return array{dossiers: list<string>, fichiers: list<array{cle: string, chemin: string, signature: string, adresse: string}>} */
    public function manifeste(User $user): array
    {
        $chemins = $this->rangement->cheminsDossiers();
        $dossiers = [];
        $fichiers = [];

        foreach (DossierClassement::where('cree_par_id', $user->id)->pluck('id') as $id) {
            if (isset($chemins[$id])) {
                $dossiers['Dossiers/'.$chemins[$id]] = true;
            }
        }

        $ajouter = function (string $cle, Courrier $courrier, string $source, ?PieceJointe $piece) use (&$fichiers, $chemins) {
            $extension = strtolower(pathinfo($source, PATHINFO_EXTENSION)) ?: 'pdf';
            $chemin = $this->rangement->cheminRelatif($courrier, $chemins, $extension);

            if ($piece) {
                $nom = SauvegardeLocale::nomPropre(pathinfo((string) $piece->nom_original, PATHINFO_FILENAME));
                $chemin = substr($chemin, 0, -strlen('.'.$extension))." - annexe {$piece->id} - {$nom}.{$extension}";
            }

            $fichiers[] = [
                'cle' => $cle,
                'chemin' => $chemin,
                // Change quand le document est remplacé, pas quand il est seulement reclassé.
                'signature' => sha1(basename($source)),
                'adresse' => route('copie-poste.fichier', ['type' => $piece ? 'piece' : 'courrier', 'id' => $piece->id ?? $courrier->id], false),
            ];
        };

        Courrier::with(['service', 'dossierClassement'])
            ->whereNotNull('fichier_path')
            ->whereHas('historiques', fn ($q) => $q->whereIn('action', ['creation', 'numerisation'])->where('auteur_id', $user->id))
            ->chunkById(200, function ($lot) use ($user, $ajouter) {
                foreach ($lot as $courrier) {
                    if ($this->peutCopierCourrier($user, $courrier)) {
                        $ajouter('c'.$courrier->id, $courrier, $courrier->fichier_path, null);
                    }
                }
            });

        PieceJointe::with(['courrier.service', 'courrier.dossierClassement'])
            ->where('ajoute_par_id', $user->id)
            ->chunkById(200, function ($lot) use ($user, $ajouter) {
                foreach ($lot as $piece) {
                    if ($this->peutCopierPiece($user, $piece)) {
                        $ajouter('p'.$piece->id, $piece->courrier, $piece->fichier_path, $piece);
                    }
                }
            });

        // Les dossiers des fichiers copiés existent aussi, même créés par un collègue.
        foreach ($fichiers as $fichier) {
            $dossiers[dirname($fichier['chemin'])] = true;
        }

        ksort($dossiers);

        return ['dossiers' => array_keys($dossiers), 'fichiers' => $fichiers];
    }

    // Le document principal appartient à la dernière personne qui l'a déposé : enregistrement ou nouvelle numérisation.
    public function peutCopierCourrier(User $user, Courrier $courrier): bool
    {
        if ($courrier->fichier_path === null) {
            return false;
        }

        $deposant = $courrier->historiques()->whereIn('action', ['creation', 'numerisation'])->reorder()->latest('id')->value('auteur_id');

        return (int) $deposant === $user->id && Gate::forUser($user)->allows('voirContenu', $courrier);
    }

    public function peutCopierPiece(User $user, PieceJointe $piece): bool
    {
        return (int) $piece->ajoute_par_id === $user->id
            && $piece->courrier !== null
            && Gate::forUser($user)->allows('voirContenu', $piece->courrier);
    }
}
