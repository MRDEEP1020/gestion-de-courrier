<?php

namespace App\Livewire\Backend;

use App\Jobs\ProcessDocumentOcr;
use App\Jobs\ReplicateFichierJob;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\Parametre;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Numériser le document')]
class ScanForm extends Component
{
    use WithFileUploads;

    // Plus petit côté accepté pour une image, en pixels, réglable depuis les paramètres.
    public static function resolutionMinimale(): int
    {
        return Parametre::actuel()->scan_resolution_minimale;
    }

    // Ne garde que l'identifiant du courrier, jamais le modèle complet.
    public int $courrierId;

    public string $numeroReference = '';

    // Utilise le mécanisme d'envoi de fichier natif de Livewire.
    public $document = null;

    // Autorise un nouveau scan tant que l'OCR n'a pas validé le document.
    public bool $dejaValide = false;

    // Bloque aussi le formulaire à l'affichage, pas seulement à l'envoi.
    public bool $estConfidentiel = false;

    public function mount(int $courrierId): void
    {
        $courrier = Courrier::findOrFail($courrierId);

        // Vérifie les droits côté serveur au lieu de faire confiance à l'identifiant envoyé par le navigateur.
        $this->authorize('renumeriser', $courrier);

        $this->courrierId = $courrierId;
        $this->numeroReference = $courrier->numero_reference;
        $this->dejaValide = $courrier->ocr_statut === 'reussi';
        // Considère comme confidentiel tout niveau supérieur au plus bas.
        $this->estConfidentiel = $courrier->confidentialite > 1;
    }

    public function numeriser(): void
    {
        $courrier = Courrier::findOrFail($this->courrierId);

        $this->authorize('renumeriser', $courrier);

        if ($courrier->ocr_statut === 'reussi') {
            Flux::toast(variant: 'danger', text: __('Ce courrier a déjà un document validé - il ne peut pas être remplacé.'));

            return;
        }

        // Refuse de scanner un courrier confidentiel, quel que soit le point d'entrée.
        if ($courrier->confidentialite > 1) {
            Flux::toast(variant: 'danger', text: __('Un courrier confidentiel ne peut pas être scanné - voir "Courrier confidentiel" dans le menu.'));

            return;
        }

        $this->validate([
            'document' => [
                'required', 'file', 'mimes:pdf,jpg,jpeg,png,tiff', 'extensions:pdf,jpg,jpeg,png,tiff,tif', 'max:20480',
                // Rejette une image trop petite pour que l'OCR en tire quelque chose.
                function (string $attribute, mixed $fichier, \Closure $fail) {
                    if (! str_starts_with((string) $fichier->getMimeType(), 'image/')) {
                        return;
                    }

                    [$largeur, $hauteur] = @getimagesize($fichier->getRealPath()) ?: [0, 0];

                    $resolutionMinimale = self::resolutionMinimale();
                    if (min($largeur, $hauteur) < $resolutionMinimale) {
                        $fail(__('Image trop petite (:l×:h px) : au moins :min px de côté sont nécessaires pour l\'OCR. Utilisez un scan ou une photo en pleine résolution.', [
                            'l' => $largeur, 'h' => $hauteur, 'min' => $resolutionMinimale,
                        ]));
                    }
                },
            ],
        ]);

        $courrier->loadMissing('service');

        $extension = $this->document->getClientOriginalExtension();

        // Range le document par année, service et numéro de référence, avec un seul document principal par courrier.
        $chemin = sprintf(
            'courriers/%d/%s/%s.%s',
            now()->year,
            $courrier->segmentClassement(),
            $courrier->numero_reference,
            $extension,
        );

        Storage::disk('s3')->putFileAs(dirname($chemin), $this->document, basename($chemin));

        // Lance la copie de secours en arrière-plan sans bloquer l'utilisateur.
        ReplicateFichierJob::dispatch($chemin)->onQueue('replication');

        // Recalcule l'empreinte et l'aperçu sécurisé du nouveau document.
        $courrier->documentRemplace = true;
        $courrier->update([
            'fichier_path' => $chemin,
            'ocr_statut' => 'en_cours',
            'texte_ocr' => null,
        ]);

        // Enregistre l'action dans l'historique du courrier.
        CourrierHistorique::create([
            'courrier_id' => $courrier->id,
            'auteur_id' => Auth::id(),
            'action' => 'numerisation',
            'commentaire' => null,
        ]);

        // Lance l'OCR en arrière-plan plutôt que pendant la requête.
        ProcessDocumentOcr::dispatch($courrier)->onQueue('ocr');

        Flux::toast(variant: 'success', text: __('Document envoyé, traitement OCR en cours.'));

        $this->redirect(route('courriers.show', ['courrierId' => $this->courrierId]), navigate: true);
    }

    public function render()
    {
        return view('frontend::scanForm');
    }
}
