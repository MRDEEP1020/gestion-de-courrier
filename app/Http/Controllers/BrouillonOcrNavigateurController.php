<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessBrouillonOcr;
use App\Models\Courrier;
use App\Models\CourrierBrouillon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Reçoit le texte qu'un navigateur a lu (Tesseract.js) sur un scan importé par le dossier surveillé, et l'enregistre
// comme le ferait le job du serveur. Le texte ne sert qu'à la recherche, au pré-remplissage et au classement :
// il ne décide d'aucun droit. Un échec de lecture remet le document au serveur (file « ocr »).
class BrouillonOcrNavigateurController extends Controller
{
    // Limite le texte reçu : une page dense fait quelques milliers de caractères, un dossier de 50 pages reste sous cette borne.
    private const LONGUEUR_MAXIMALE = 300000;

    public function __invoke(Request $request, CourrierBrouillon $brouillon): JsonResponse
    {
        abort_unless(config('services.ocr.navigateur'), 404);

        $utilisateur = Auth::user();

        abort_unless($utilisateur->can('numeriser', Courrier::class) || $utilisateur->can('create', Courrier::class), 403);
        // Seule la personne qui a importé le document peut en déposer le texte.
        abort_unless($brouillon->cree_par_id === $utilisateur->id, 403);

        // Un seul résultat par document : refuse un second envoi, ou un document déjà lu par le serveur.
        if ($brouillon->ocr_statut !== 'en_cours' || $brouillon->texte_ocr !== null) {
            return response()->json(['statut' => 'deja_traite'], 409);
        }

        $donnees = $request->validate([
            'echec' => ['sometimes', 'boolean'],
            'texte' => ['nullable', 'string', 'max:'.self::LONGUEUR_MAXIMALE],
            'confiance' => ['nullable', 'integer', 'between:0,100'],
        ]);

        // Le navigateur n'a pas pu lire le document : le serveur prend le relais.
        if ($donnees['echec'] ?? false) {
            ProcessBrouillonOcr::dispatch($brouillon)->onQueue('ocr');

            return response()->json(['statut' => 'repris_par_le_serveur'], 202);
        }

        ProcessBrouillonOcr::appliquerResultat($brouillon, trim((string) ($donnees['texte'] ?? '')), $donnees['confiance'] ?? null);

        return response()->json(['statut' => $brouillon->ocr_statut]);
    }
}
