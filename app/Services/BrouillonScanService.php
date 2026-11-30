<?php

namespace App\Services;

use App\Jobs\ProcessBrouillonOcr;
use App\Jobs\ReplicateFichierJob;
use App\Models\CourrierBrouillon;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Crée un brouillon à partir d'un document envoyé, avec des règles de validation partagées entre les points d'entrée.
class BrouillonScanService
{
    public static function reglesValidation(int $resolutionMinimale): array
    {
        return [
            'required', 'file', 'mimes:pdf,jpg,jpeg,png,tiff', 'extensions:pdf,jpg,jpeg,png,tiff,tif', 'max:20480',
            function (string $attribute, mixed $fichier, Closure $fail) use ($resolutionMinimale) {
                if (! str_starts_with((string) $fichier->getMimeType(), 'image/')) {
                    return;
                }

                [$largeur, $hauteur] = @getimagesize($fichier->getRealPath()) ?: [0, 0];

                if (min($largeur, $hauteur) < $resolutionMinimale) {
                    $fail(__('Image trop petite (:l×:h px) : au moins :min px de côté sont nécessaires pour l\'OCR. Utilisez un scan ou une photo en pleine résolution.', [
                        'l' => $largeur, 'h' => $hauteur, 'min' => $resolutionMinimale,
                    ]));
                }
            },
        ];
    }

    // Distingue un import manuel d'un import par le dossier surveillé, manuel par défaut.
    // Avec $ocrNavigateur, le navigateur de l'agent lit le scan et renvoie le texte (voir BrouillonOcrNavigateurController) :
    // le brouillon passe « en cours » sans job serveur, et le moniteur d'erreurs le reprend s'il reste bloqué plus de 30 minutes.
    public function creer(UploadedFile $document, string $source = CourrierBrouillon::SOURCE_MANUEL, bool $ocrNavigateur = false): CourrierBrouillon
    {
        $extension = $document->getClientOriginalExtension();

        // Utilise un chemin temporaire, car le service et le numéro ne sont pas encore connus.
        $chemin = sprintf('brouillons/%s.%s', Str::uuid(), $extension);

        Storage::disk('s3')->putFileAs(dirname($chemin), $document, basename($chemin));

        // Lance la copie de secours en arrière-plan dès le dépôt.
        ReplicateFichierJob::dispatch($chemin)->onQueue('replication');

        $brouillon = CourrierBrouillon::create([
            'fichier_path' => $chemin,
            'nom_original' => $document->getClientOriginalName(),
            'type_mime' => $document->getMimeType(),
            'taille' => $document->getSize(),
            'cree_par_id' => Auth::id(),
            'source' => $source,
            'ocr_statut' => $ocrNavigateur ? 'en_cours' : 'non_traite',
        ]);

        // Ne lance jamais l'OCR pendant la requête.
        if (! $ocrNavigateur) {
            ProcessBrouillonOcr::dispatch($brouillon)->onQueue('ocr');
        }

        return $brouillon;
    }
}
