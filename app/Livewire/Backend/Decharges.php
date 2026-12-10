<?php

namespace App\Livewire\Backend;

use App\Models\Service;
use App\Models\TransfertService;
use App\Services\WorkflowService;
use Carbon\Carbon;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

#[Title('Décharges')]
class Decharges extends Component
{
    use WithPagination;

    public const ONGLET_A_DECHARGER = 'a_decharger';

    public const ONGLET_SUIVI = 'suivi';

    #[Url]
    public string $onglet = '';

    public string $filtre = 'a_signer';

    public string $recherche = '';

    public string $serviceId = '';

    public string $dateDebut = '';

    public string $dateFin = '';

    public ?int $transfertASigner = null;

    public ?int $transfertAAccepter = null;

    // Vrai quand la personne qui accepte reçoit aussi l'original et signe dans le même geste.
    public bool $signerAussi = false;

    public function mount(): void
    {
        abort_unless($this->peutSigner || $this->peutSuivre, 403);

        $this->onglet = $this->ongletPermis($this->onglet);
    }

    // Ouvre « À décharger » à toute personne qui peut signer, et le suivi complet à l'accueil.
    #[Computed]
    public function peutSigner(): bool
    {
        return (bool) Auth::user()?->hasPrivilege('courriers.signer_decharge');
    }

    #[Computed]
    public function peutSuivre(): bool
    {
        return (bool) Auth::user()?->hasPrivilege('courriers.marquer_original_remis');
    }

    // Réserve le filtre « Tous » (signées par d'autres comprises) aux responsables.
    #[Computed]
    public function peutVoirTous(): bool
    {
        return $this->peutSigner && Auth::user()->hasPrivilege('courriers.voir_toutes_decharges');
    }

    // Réserve le document de décharge à qui en a le privilège.
    #[Computed]
    public function peutVoirDecharge(): bool
    {
        return (bool) Auth::user()?->hasPrivilege('courriers.voir_decharge');
    }

    private function ongletPermis(string $onglet): string
    {
        return match (true) {
            $onglet === self::ONGLET_A_DECHARGER && $this->peutSigner => $onglet,
            $onglet === self::ONGLET_SUIVI && $this->peutSuivre => $onglet,
            default => $this->peutSigner ? self::ONGLET_A_DECHARGER : self::ONGLET_SUIVI,
        };
    }

    public function changerOnglet(string $onglet): void
    {
        $this->onglet = $this->ongletPermis($onglet);
        $this->reinitialiserFiltres();
    }

    public function updated(string $property): void
    {
        if ($property === 'onglet') {
            $this->onglet = $this->ongletPermis($this->onglet);
        }

        if (in_array($property, ['onglet', 'filtre', 'recherche', 'serviceId', 'dateDebut', 'dateFin'], true)) {
            $this->resetPage();
        }
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset(['recherche', 'serviceId', 'dateDebut', 'dateFin']);
        $this->filtre = 'a_signer';
        $this->resetPage();
    }

    private function dateValide(string $date): ?Carbon
    {
        if (! preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date)) {
            return null;
        }

        try {
            $valide = Carbon::createFromFormat('!Y-m-d', $date);

            return $valide && $valide->format('Y-m-d') === $date ? $valide : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // Garde le dernier transfert de chaque courrier : seule sa décharge compte encore.
    private function derniersTransferts(Builder $query): Builder
    {
        return $query->whereIn('transferts_service.id', fn ($sous) => $sous->selectRaw('max(id)')->from('transferts_service')->groupBy('courrier_id'));
    }

    // Liste les décharges que je peux signer : entité ou sous-entité, accepté, sans signature, sans être celui qui a transféré ou remis.
    private function filtreASigner(Builder $query): Builder
    {
        $moi = Auth::user();

        return $query
            ->whereNull('transferts_service.reception_signee_le')
            ->whereIn('transferts_service.service_id', $moi->idsServicesDechargeables())
            ->where(fn ($w) => $w->whereNull('transferts_service.transfere_par_id')->orWhere('transferts_service.transfere_par_id', '!=', $moi->id))
            ->where(fn ($w) => $w->whereNull('transferts_service.original_remis_par_id')->orWhere('transferts_service.original_remis_par_id', '!=', $moi->id))
            ->whereHas('courrier', fn (Builder $courrier) => $courrier
                ->where('confidentialite', '<=', $moi->niveauConfidentialiteEffectif())
                ->where('confidentiel_direct', false));
    }

    // Liste les courriers transférés à mon entité ou à une entité dont je dépends, qui attendent encore d'être acceptés.
    private function filtreAAccepter(Builder $query): Builder
    {
        $moi = Auth::user();

        return $query
            ->where('transferts_service.statut', TransfertService::EN_ATTENTE)
            ->whereIn('transferts_service.service_id', $moi->idsServicesDechargeables())
            ->whereHas('courrier', fn (Builder $courrier) => $courrier
                ->where('confidentialite', '<=', $moi->niveauConfidentialiteEffectif())
                ->where('confidentiel_direct', false));
    }

    private function aSignerAcceptes(Builder $query): Builder
    {
        return $this->filtreASigner($query
            ->where('transferts_service.statut', TransfertService::ACCEPTE)
            ->whereNotNull('transferts_service.numero_decharge'));
    }

    // Réunit, pour l'entité, les courriers à accepter et ceux dont la décharge reste à signer.
    private function requeteADecharger(): Builder
    {
        $moi = Auth::user();
        $query = $this->derniersTransferts(TransfertService::query());

        return match ($this->filtre === 'tous' && ! $this->peutVoirTous ? 'a_signer' : $this->filtre) {
            // Tout ce qui concerne mon entité, signé ou non, par n'importe qui.
            'tous' => $query
                ->whereIn('transferts_service.service_id', $moi->idsServicesDechargeables())
                ->where(fn (Builder $w) => $w
                    ->where(fn (Builder $x) => $x->where('transferts_service.statut', TransfertService::ACCEPTE)->whereNotNull('transferts_service.numero_decharge'))
                    ->orWhere('transferts_service.statut', TransfertService::EN_ATTENTE))
                ->whereHas('courrier', fn (Builder $courrier) => $courrier
                    ->where('confidentialite', '<=', $moi->niveauConfidentialiteEffectif())
                    ->where('confidentiel_direct', false)),
            'signees_par_moi' => $query
                ->where('transferts_service.statut', TransfertService::ACCEPTE)
                ->whereNotNull('transferts_service.numero_decharge')
                ->where('transferts_service.reception_signee_par_id', $moi->id),
            default => $query->where(fn (Builder $w) => $w
                ->where(fn (Builder $x) => $this->aSignerAcceptes($x))
                ->orWhere(fn (Builder $x) => $this->filtreAAccepter($x))),
        };
    }

    private function requeteSuivi(): Builder
    {
        $visibles = fn (Builder $query) => $query->visiblePar(Auth::user());

        return TransfertService::query()
            ->where('transferts_service.statut', TransfertService::ACCEPTE)
            ->whereNotNull('transferts_service.numero_decharge')
            ->whereHas('courrier', $visibles)
            ->when($this->filtre === 'a_signer', fn (Builder $query) => $query->whereNull('transferts_service.reception_signee_le'))
            ->when($this->filtre === 'signees', fn (Builder $query) => $query->whereNotNull('transferts_service.reception_signee_le'));
    }

    // Compte les décharges qui attendent une signature de ma part, pour le badge de l'onglet.
    #[Computed]
    public function nombreADecharger(): int
    {
        if (! $this->peutSigner) {
            return 0;
        }

        return $this->derniersTransferts(TransfertService::query())
            ->where(fn (Builder $w) => $w
                ->where(fn (Builder $x) => $this->aSignerAcceptes($x))
                ->orWhere(fn (Builder $x) => $this->filtreAAccepter($x)))
            ->count();
    }

    // Compte les décharges que j'ai signées moi-même, pour l'indicateur de la page.
    #[Computed]
    public function nombreSigneesParMoi(): int
    {
        return $this->derniersTransferts(TransfertService::query())
            ->where('transferts_service.statut', TransfertService::ACCEPTE)
            ->whereNotNull('transferts_service.numero_decharge')
            ->where('transferts_service.reception_signee_par_id', Auth::id())
            ->count();
    }

    // ===== Accepter depuis la liste (même règle et même effet que sur la fiche du courrier) =====

    private function transfertAcceptable(?int $transfertId, bool $signerAussi): ?TransfertService
    {
        $transfert = TransfertService::with(['courrier.dernierTransfert', 'decidePar:id,name'])->find($transfertId);

        abort_if($transfert?->courrier === null || $transfert->courrier->dernierTransfert?->id !== $transfert->id, 404);

        if ($transfert->statut !== TransfertService::EN_ATTENTE) {
            Flux::toast(variant: 'warning', text: __('Ce courrier n\'attend plus d\'être accepté.'));
            Flux::modal('accepter-courrier')->close();
            $this->transfertAAccepter = null;

            return null;
        }

        // « Accepter et signer » est ouvert à toute personne de l'entité ; accepter seul (sans signer) ne reste qu'au chef, en secours.
        $this->authorize($signerAussi ? 'accepterDansLEntite' : 'accepterTransfert', $transfert->courrier);

        return $transfert;
    }

    // Donne les entités dont je peux signer la décharge, pour proposer « Accepter et signer » seulement à qui le peut.
    #[Computed]
    public function mesServicesDechargeables(): array
    {
        return $this->peutSigner ? Auth::user()->idsServicesDechargeables() : [];
    }

    public function preparerAcceptation(int $transfertId, bool $signerAussi = false): void
    {
        if ($this->transfertAcceptable($transfertId, $signerAussi) === null) {
            return;
        }

        $this->signerAussi = $signerAussi;
        $this->transfertAAccepter = $transfertId;
        Flux::modal('accepter-courrier')->show();
    }

    public function accepter(WorkflowService $workflow): void
    {
        $transfert = $this->transfertAcceptable($this->transfertAAccepter, $this->signerAussi);

        if ($transfert === null) {
            return;
        }

        try {
            // Si la signature suit, « Décharge signée » prévient déjà l'accueil : pas de seconde notification pour le même geste.
            $workflow->accepterTransfert($transfert->courrier, Auth::user(), notifierAcceptation: ! $this->signerAussi);
        } catch (RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $signer = $this->signerAussi;
        $this->reset('transfertAAccepter', 'signerAussi');
        Flux::modal('accepter-courrier')->close();

        // Accepte et signe d'un seul geste : la signature reprend les mêmes règles que « Signer la décharge ».
        if ($signer) {
            $courrier = $transfert->courrier->refresh();

            if (! Auth::user()->can('signerReceptionOriginal', $courrier)) {
                $workflow->prevenirAcceptation($courrier, Auth::user());
                Flux::toast(variant: 'warning', text: __('Courrier accepté, mais vous ne pouvez pas signer sa décharge : elle reste à signer par une autre personne de l\'entité.'));

                return;
            }

            try {
                $workflow->signerReceptionOriginal($courrier, Auth::user());
            } catch (RuntimeException $e) {
                $workflow->prevenirAcceptation($courrier, Auth::user());
                Flux::toast(variant: 'warning', text: __('Courrier accepté, mais la décharge n\'a pas pu être signée : :motif', ['motif' => $e->getMessage()]));

                return;
            }

            Flux::toast(variant: 'success', text: __('Courrier accepté et décharge signée - vous pouvez maintenant l\'affecter.'));

            return;
        }

        Flux::toast(variant: 'success', text: __('Courrier accepté - sa décharge est à signer à la réception de l\'original.'));
    }

    #[Computed]
    public function transfertEnAcceptation(): ?TransfertService
    {
        return $this->transfertAAccepter
            ? TransfertService::with(['courrier:id,numero_reference,objet,expediteur_organisation,expediteur_nom,confidentialite', 'service:id,nom', 'transferePar:id,name'])->find($this->transfertAAccepter)
            : null;
    }

    // Recharge la décharge choisie et vérifie, au moment même, que je peux encore la signer.
    private function transfertSignable(?int $transfertId): ?TransfertService
    {
        $transfert = TransfertService::with(['courrier.dernierTransfert', 'receptionSigneePar:id,name'])->find($transfertId);

        abort_if($transfert?->courrier === null || $transfert->courrier->dernierTransfert?->id !== $transfert->id, 404);

        if ($transfert->reception_signee_le !== null) {
            Flux::toast(variant: 'warning', text: __('Cette décharge vient d\'être signée par :nom.', ['nom' => $transfert->receptionSigneePar?->name ?? __('une autre personne')]));
            Flux::modal('signer-decharge')->close();
            $this->transfertASigner = null;

            return null;
        }

        $this->authorize('signerReceptionOriginal', $transfert->courrier);

        return $transfert;
    }

    public function preparerSignature(int $transfertId): void
    {
        if ($this->transfertSignable($transfertId) === null) {
            return;
        }

        $this->transfertASigner = $transfertId;
        Flux::modal('signer-decharge')->show();
    }

    // Signe la décharge : la première signature de l'entité la verrouille et ouvre le courrier au signataire.
    public function signer(WorkflowService $workflow): void
    {
        $transfert = $this->transfertSignable($this->transfertASigner);

        if ($transfert === null) {
            return;
        }

        try {
            $workflow->signerReceptionOriginal($transfert->courrier, Auth::user());
        } catch (RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $this->transfertASigner = null;
        Flux::modal('signer-decharge')->close();
        Flux::toast(variant: 'success', text: __('Décharge signée - le courrier est maintenant dans « Signées par moi » et le chef de l\'entité est prévenu.'));
    }

    #[Computed]
    public function transfertEnSignature(): ?TransfertService
    {
        return $this->transfertASigner
            ? TransfertService::with(['courrier:id,numero_reference,objet,expediteur_organisation,expediteur_nom,confidentialite', 'service:id,nom'])->find($this->transfertASigner)
            : null;
    }

    public function render()
    {
        $query = $this->onglet === self::ONGLET_A_DECHARGER ? $this->requeteADecharger() : $this->requeteSuivi();

        $decharges = $query
            ->when(ctype_digit($this->serviceId), fn (Builder $query) => $query->where('transferts_service.service_id', (int) $this->serviceId))
            ->when(($date = $this->dateValide($this->dateDebut)) !== null, fn (Builder $query) => $query->whereDate('transferts_service.decide_le', '>=', $date))
            ->when(($date = $this->dateValide($this->dateFin)) !== null, fn (Builder $query) => $query->whereDate('transferts_service.decide_le', '<=', $date))
            ->when(trim($this->recherche) !== '', function (Builder $query) {
                $terme = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->recherche)).'%';
                $query->where(function (Builder $query) use ($terme) {
                    $query->where('transferts_service.numero_decharge', 'like', $terme)
                        ->orWhereHas('courrier', function (Builder $courrier) use ($terme) {
                            $courrier->where('numero_reference', 'like', $terme)
                                // Cherche dans l'objet et l'expéditeur seulement quand ils sont lisibles sur l'enveloppe.
                                ->orWhere(fn (Builder $lisible) => $lisible->where('confidentialite', '<=', 1)->where(fn (Builder $texte) => $texte
                                    ->where('objet', 'like', $terme)
                                    ->orWhere('expediteur_organisation', 'like', $terme)
                                    ->orWhere('expediteur_nom', 'like', $terme)));
                        });
                });
            })
            ->with([
                'courrier:id,numero_reference,objet,expediteur_organisation,expediteur_nom,date_mouvement,type_document,confidentialite,statut',
                'service:id,nom',
                'decidePar:id,name',
                'receptionSigneePar:id,name',
            ])
            // Place en tête les courriers qui attendent encore d'être acceptés, qui n'ont pas de date de décision.
            ->orderByRaw('coalesce(transferts_service.decide_le, transferts_service.created_at) desc')
            ->paginate(15);

        $services = $this->onglet === self::ONGLET_A_DECHARGER
            ? Service::query()->whereIn('id', Auth::user()->idsServicesDechargeables())->orderBy('nom')->get(['id', 'nom'])
            : Service::query()
                ->whereIn('id', TransfertService::query()
                    ->select('service_id')
                    ->where('statut', TransfertService::ACCEPTE)
                    ->whereNotNull('numero_decharge')
                    ->whereHas('courrier', fn (Builder $query) => $query->visiblePar(Auth::user()))
                    ->distinct())
                ->orderBy('nom')->get(['id', 'nom']);

        return view('livewire.frontend.decharges', compact('decharges', 'services'));
    }
}
