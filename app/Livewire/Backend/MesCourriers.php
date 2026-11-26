<?php

namespace App\Livewire\Backend;

use App\Concerns\ChoixServiceCascade;
use App\Models\Courrier;
use App\Models\Service;
use App\Services\WorkflowService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

// Page de la réceptionniste qui liste ses courriers entrants enregistrés, étape par étape, jusqu'à la remise de l'original.
#[Title('Mes courriers')]
class MesCourriers extends Component
{
    use ChoixServiceCascade;
    use WithPagination;

    // Onglet des courriers dont le dernier transfert est accepté, même s'ils sont déjà affectés.
    public const ONGLETS = ['en_attente_de_transfert', 'en_cours_de_transfert', 'acceptes'];

    #[Url]
    public string $onglet = 'en_attente_de_transfert';

    // Garde les identifiants cochés pour agir sur plusieurs courriers à la fois.
    public array $selection = [];

    // Recherche et filtres de l'onglet courant, vides quand il n'y a pas de filtre.
    #[Url]
    public string $recherche = '';

    #[Url]
    public string $typeDocument = '';

    #[Url]
    public string $priorite = '';

    #[Url]
    public string $periode = '';

    #[Url]
    public string $dateDebut = '';

    #[Url]
    public string $dateFin = '';

    #[Url]
    public string $serviceId = '';

    private const FILTRES = ['recherche', 'typeDocument', 'priorite', 'periode', 'dateDebut', 'dateFin', 'serviceId'];

    public function mount(): void
    {
        // Réserve la page au privilège de lecture de Mes courriers.
        $this->authorize('voirMesCourriers', Courrier::class);

        if (! in_array($this->onglet, self::ONGLETS, true)) {
            $this->onglet = 'en_attente_de_transfert';
        }
    }

    public function changerOnglet(string $onglet): void
    {
        if (! in_array($onglet, self::ONGLETS, true)) {
            return;
        }

        $this->onglet = $onglet;
        $this->reset('selection');
        $this->reinitialiserCascade();
        $this->resetPage();
    }

    // Revient à la première page et vide la sélection quand un filtre change.
    public function updated(string $nom): void
    {
        if (in_array($nom, self::FILTRES, true)) {
            $this->reset('selection');
            $this->resetPage();
        }
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset(self::FILTRES);
        $this->reset('selection');
        $this->resetPage();
    }

    // Retourne les courriers entrants créés par l'utilisateur, base de la liste et des cartes du tableau de bord.
    private function mesCourriers()
    {
        return Courrier::query()->enregistresPar(Auth::user());
    }

    // Pagine la liste et applique la recherche et les filtres comme dans « Tous les courriers ».
    #[Computed]
    public function courriers()
    {
        [$periodeDebut, $periodeFin] = match ($this->periode) {
            'aujourd_hui' => [now()->startOfDay(), now()->endOfDay()],
            'cette_semaine' => [now()->startOfWeek(), now()->endOfWeek()],
            'ce_mois' => [now()->startOfMonth(), now()->endOfMonth()],
            'cette_annee' => [now()->startOfYear(), now()->endOfYear()],
            default => [null, null],
        };

        return $this->mesCourriers()
            ->ongletMesCourriers($this->onglet)
            ->when($this->recherche !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('numero_reference', 'like', "%{$this->recherche}%")
                ->orWhere('objet', 'like', "%{$this->recherche}%")
                ->orWhere('expediteur_nom', 'like', "%{$this->recherche}%")
                ->orWhere('expediteur_organisation', 'like', "%{$this->recherche}%")))
            ->when($this->typeDocument !== '', fn ($q) => $q->where('type_document', $this->typeDocument))
            ->when($this->priorite !== '', fn ($q) => $q->where('priorite', $this->priorite))
            ->when($periodeDebut, fn ($q) => $q->whereBetween('date_mouvement', [$periodeDebut, $periodeFin]))
            ->when($this->dateDebut !== '', fn ($q) => $q->whereDate('date_mouvement', '>=', $this->dateDebut))
            ->when($this->dateFin !== '', fn ($q) => $q->whereDate('date_mouvement', '<=', $this->dateFin))
            ->when($this->serviceId !== '', fn ($q) => $q->where('service_id', (int) $this->serviceId))
            ->with(['service', 'dernierTransfert.service'])
            ->latest('date_mouvement')
            ->paginate(10);
    }

    // Ne propose que les services auxquels l'agent a réellement envoyé des courriers.
    #[Computed]
    public function servicesDeMesCourriers()
    {
        return Service::query()
            ->whereIn('id', $this->mesCourriers()->whereNotNull('service_id')->select('service_id'))
            ->orderBy('nom')
            ->get(['id', 'nom']);
    }

    public function filtresActifs(): bool
    {
        return collect(self::FILTRES)->contains(fn ($nom) => $this->{$nom} !== '');
    }

    // Transfère les courriers cochés vers un service, en ignorant ceux qui ne sont plus transférables.
    public function transfererSelection(WorkflowService $workflow): void
    {
        $service = $this->serviceChoisiOuEchec();

        if (! $service) {
            return;
        }

        $utilisateur = Auth::user();
        $transferes = 0;

        foreach (Courrier::query()->whereIn('id', $this->selection)->where('statut', 'en_attente_de_transfert')->get() as $courrier) {
            if (! $utilisateur->can('transferer', $courrier)) {
                continue;
            }

            try {
                $workflow->transfererAuService($courrier, $service, $utilisateur);
                $transferes++;
            } catch (RuntimeException $e) {
                report($e);
            }
        }

        $this->reset('selection');
        $this->reinitialiserCascade();
        unset($this->courriers);

        Flux::modal('transferer-selection-modal')->close();
        Flux::toast(
            variant: $transferes > 0 ? 'success' : 'warning',
            text: $transferes > 0
                ? __(':n courrier(s) transféré(s) au service :nom - en attente de son acceptation.', ['n' => $transferes, 'nom' => $service->nom])
                : __('Aucun courrier sélectionné n\'a pu être transféré.'),
        );
    }

    // Marque plusieurs originaux comme remis au service en une fois, en vérifiant chaque courrier.
    public function marquerOriginauxRemis(WorkflowService $workflow): void
    {
        $utilisateur = Auth::user();
        $remis = 0;

        foreach (Courrier::query()->whereIn('id', $this->selection)->with('dernierTransfert')->get() as $courrier) {
            if (! $utilisateur->can('marquerOriginalRemis', $courrier)) {
                continue;
            }

            try {
                $workflow->marquerOriginalRemis($courrier, $utilisateur);
                $remis++;
            } catch (RuntimeException $e) {
                report($e);
            }
        }

        $this->reset('selection');
        unset($this->courriers);

        Flux::modal('remise-originaux-modal')->close();
        Flux::toast(
            variant: $remis > 0 ? 'success' : 'warning',
            text: $remis > 0
                ? __(':n original(aux) marqué(s) comme remis.', ['n' => $remis])
                : __('Aucun original sélectionné n\'a pu être marqué comme remis.'),
        );
    }

    // Recharge la liste quand une notification arrive en direct.
    #[On('notifications-mises-a-jour')]
    public function actualiserEnDirect(): void {}

    public function render()
    {
        return view('frontend::mesCourriers');
    }
}
