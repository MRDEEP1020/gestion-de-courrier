<?php

namespace App\Http\Controllers;

use App\Livewire\Backend\Rapports;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

// Affiche un rapport en PDF dans le navigateur, sur sa propre adresse : le rapport est régénéré à CHAQUE chargement,
// donc un simple rafraîchissement de la page (F5) le met à jour avec les données du moment (demande du 2026-11-26).
// Deux adresses : la page « visionneuse » (titre du rapport et logo NSIA dans l'onglet, le PDF seul n'ayant pas
// de page web autour) et le fichier PDF qu'elle affiche. Mêmes critères, droits et contenu que la page « Rapports ».
class RapportPdfController extends Controller
{
    private const CRITERES = ['rapport', 'dateDebut', 'dateFin', 'service', 'sens', 'type', 'priorite', 'statut', 'confidentialite', 'personne', 'dossier', 'remis', 'signe'];

    public function visionneuse(Request $request, string $famille): View
    {
        $rapports = $this->rapports($request, $famille);

        return view('rapports.visionneuse', [
            'titre' => $rapports->titreRapport(),
            'fichier' => route('rapports.pdf.fichier', ['famille' => $famille] + $request->only(self::CRITERES)),
            'retour' => route('rapports.index', ['famille' => $famille]),
        ]);
    }

    public function fichier(Request $request, string $famille): Response
    {
        return $this->rapports($request, $famille)->pdf()->withHeaders([
            // Jamais de copie en cache : rafraîchir doit toujours régénérer.
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    private function rapports(Request $request, string $famille): Rapports
    {
        /** @var Rapports $rapports */
        $rapports = Livewire::new(Rapports::class);

        foreach (self::CRITERES as $critere) {
            if (is_string($request->query($critere))) {
                $rapports->{$critere} = $request->query($critere);
            }
        }

        // Applique les droits de la famille (403 / 404 comme la page) et les dates par défaut.
        $rapports->mount($famille);

        return $rapports;
    }
}
