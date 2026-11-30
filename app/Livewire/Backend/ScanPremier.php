<?php

namespace App\Livewire\Backend;

use App\Concerns\RangementScansLocaux;
use App\Models\Courrier;
use App\Models\CourrierBrouillon;
use App\Services\BrouillonScanService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

// Point d'entrée « scan d'abord », sans courrier existant au départ.
#[Title('Numériser un nouveau courrier')]
class ScanPremier extends Component
{
    // Range les scans sur le poste.
    use RangementScansLocaux;
    use WithFileUploads, WithPagination;

    // Utilise le mécanisme d'envoi de fichier natif de Livewire.
    public $document = null;

    // Recherche dans le tableau des documents importés depuis le dossier surveillé.
    public string $rechercheImports = '';

    // Refuse la page sans le privilège de numérisation, au lieu de laisser un bouton qui échoue.
    // Identifiant de l'agent, utilisé pour écouter son canal privé.
    public int $agentId = 0;

    public function mount(): void
    {
        $this->authorize('numeriser', Courrier::class);

        $this->agentId = (int) Auth::id();
    }

    // Met à jour le statut OCR du tableau quand un de ses brouillons est lu, sans recharger la page.
    #[On('echo-private:App.Models.User.{agentId},.brouillon.ocr.termine')]
    // Se rafraîchit aussi quand le navigateur de cet agent vient de déposer le texte d'un scan (sans temps réel).
    #[On('ocr-navigateur-termine')]
    public function brouillonOcrTermine(): void
    {
        unset($this->importsDossierSurveille);
    }

    // Revient à la première page à chaque recherche pour ne pas rester sur une page vide.
    public function updated($nom): void
    {
        if ($nom === 'rechercheImports') {
            $this->resetPage('importsPage');
        }
    }

    public function numeriser(): void
    {
        $this->authorize('numeriser', Courrier::class);
        $this->validate(['document' => BrouillonScanService::reglesValidation(ScanForm::resolutionMinimale())]);

        $brouillon = app(BrouillonScanService::class)->creer($this->document);

        // Laisse l'opérateur sur cette page, le brouillon sera repris par un agent qui peut l'enregistrer.
        if (! Auth::user()->can('create', Courrier::class)) {
            $this->reset('document');
            Flux::toast(variant: 'success', text: __('Document envoyé, traitement en cours. Il sera enregistré par un agent.'));

            return;
        }

        Flux::toast(variant: 'success', text: __('Document envoyé, traitement en cours. Vous pouvez enchaîner un autre scan ou continuer l\'enregistrement.'));

        $this->redirect(route('courriers.nouveau', ['brouillonId' => $brouillon->id]), navigate: true);
    }

    // Importe automatiquement un scan arrivé dans le dossier surveillé, sans notification ni rechargement de page.
    public function numeriserAutomatique(): array
    {
        $this->authorize('numeriser', Courrier::class);
        $this->validate(['document' => BrouillonScanService::reglesValidation(ScanForm::resolutionMinimale())]);

        // Avec OCR_NAVIGATEUR, le navigateur de l'agent lit le scan : le serveur n'en lance pas la lecture.
        $ocrNavigateur = (bool) config('services.ocr.navigateur');
        $brouillon = app(BrouillonScanService::class)->creer($this->document, CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE, $ocrNavigateur);

        $this->reset('document');
        unset($this->importsDossierSurveille);

        return [
            'brouillonId' => $brouillon->id,
            'nomOriginal' => $brouillon->nom_original,
            'ocrNavigateur' => $ocrNavigateur,
        ];
    }

    // Liste tous les documents importés par le dossier surveillé, qu'ils soient en attente ou déjà enregistrés.
    #[Computed]
    public function importsDossierSurveille()
    {
        return CourrierBrouillon::query()
            ->where('source', CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE)
            ->with('creePar:id,name')
            ->when($this->rechercheImports !== '', fn ($q) => $q->where('nom_original', 'like', "%{$this->rechercheImports}%"))
            ->latest()
            ->paginate(10, ['id', 'nom_original', 'ocr_statut', 'created_at', 'cree_par_id', 'finalise_le'], 'importsPage');
    }

    public function render()
    {
        return view('frontend::scanPremier');
    }
}
