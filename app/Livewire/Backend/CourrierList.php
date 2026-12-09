<?php

namespace App\Livewire\Backend;

use App\Concerns\ChoixServiceCascade;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\DossierClassement;
use App\Models\Service;
use App\Models\TransfertService;
use App\Services\DossierClassementService;
use App\Services\PortefeuilleCourriers;
use App\Services\WorkflowService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

#[Title('Tous les courriers')]
class CourrierList extends Component
{
    // Service destinataire du transfert groupé.
    use ChoixServiceCascade;
    use WithPagination;

    // Critères de recherche, gardés sous forme de simples valeurs.
    #[Url]
    public string $numero = '';

    #[Url]
    public string $objet = '';

    #[Url]
    public string $expediteur = '';

    // Recherche dans le texte du document scanné, pour retrouver un courrier par un fragment de son contenu.
    #[Url]
    public string $contenu = '';

    // Filtres sur le type de document, saisi librement, et sur le niveau de confidentialité, gardé en texte comme les autres.
    #[Url]
    public string $typeDocument = '';

    #[Url]
    public string $confidentialite = '';

    #[Url]
    public string $dateDebut = '';

    #[Url]
    public string $dateFin = '';

    #[Url]
    public ?int $serviceId = null;

    #[Url]
    public string $statut = '';

    // Valeur spéciale du filtre de statut qui regroupe tous les courriers encore en circuit.
    public const STATUT_ACTIFS = 'actifs';

    // Valeur spéciale du filtre : originaux remis par l'accueil dont la réception attend ma signature (décharge).
    public const STATUT_ORIGINAUX_A_SIGNER = 'originaux_a_signer';

    #[Url]
    public string $sens = '';

    // Colonnes sur lesquelles on a le droit de trier, pour ne jamais accepter un nom de colonne venu du navigateur.
    private const COLONNES_TRIABLES = ['numero_reference', 'date_mouvement'];

    #[Url]
    public string $tri = 'date_mouvement';

    #[Url]
    public string $direction = 'desc';

    // Filtres rapides de priorité et de période, en plus des filtres avancés.
    #[Url]
    public string $priorite = '';

    #[Url]
    public string $periode = '';

    // Recherche unique de la barre de navigation, qui cherche à la fois dans la référence, l'objet et l'expéditeur.
    #[Url]
    public string $q = '';

    // Courrier affiché dans le panneau d'aperçu, rechargé et réautorisé à chaque requête.
    public ?int $courrierApercuId = null;

    // Cases cochées pour les actions groupées, conservées d'une page à l'autre et revérifiées une par une au moment d'agir.
    public array $selectionnes = [];

    // Dossier choisi pour le classement en masse, revérifié avant d'agir.
    public ?int $dossierChoisi = null;

    // Suppression d'un courrier, avec un motif obligatoire.
    public string $motifSuppression = '';

    public function mount(): void
    {
        $this->authorize('rechercher', Courrier::class);
    }

    // Supprime un courrier sans l'effacer de la base, en le notant dans l'historique, sauf s'il est archivé.
    public function supprimerCourrier(int $courrierId): void
    {
        $courrier = Courrier::findOrFail($courrierId);
        $this->authorize('delete', $courrier);

        $this->validate(['motifSuppression' => ['required', 'string', 'min:5', 'max:500']], [], ['motifSuppression' => __('motif')]);

        DB::transaction(function () use ($courrier) {
            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => Auth::id(),
                'action' => 'suppression',
                'commentaire' => $this->motifSuppression,
            ]);

            $courrier->delete();
        });

        $this->reset('motifSuppression', 'courrierApercuId');
        $this->selectionnes = array_values(array_diff($this->selectionnes, [$courrier->id]));
        unset($this->resultats, $this->courrierApercu);

        Flux::modal('courrier-suppression')->close();
        Flux::toast(variant: 'success', text: __('Courrier :ref supprimé.', ['ref' => $courrier->numero_reference]));
    }

    public function basculerSelectionPage(): void
    {
        $idsPage = $this->resultats->pluck('id')->all();

        $this->selectionnes = array_diff($idsPage, $this->selectionnes) === []
            ? array_values(array_diff($this->selectionnes, $idsPage))
            : array_values(array_unique([...$this->selectionnes, ...$idsPage]));
    }

    // Affichage du bouton de transfert à quiconque a un privilège de transfert, l'autorisation réelle étant vérifiée courrier par courrier.
    #[Computed]
    public function peutTransfererAuMoinsUnCourrier(): bool
    {
        $utilisateur = Auth::user();

        return $utilisateur->hasPrivilege('courriers.transferer_tout') || $utilisateur->hasPrivilege('courriers.transferer_propre');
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

        foreach (Courrier::query()->whereIn('id', $this->selectionnes)->where('statut', 'en_attente_de_transfert')->get() as $courrier) {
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

        $this->selectionnes = [];
        $this->reinitialiserCascade();
        unset($this->resultats);

        Flux::modal('transferer-selection-liste-modal')->close();
        Flux::toast(
            variant: $transferes > 0 ? 'success' : 'warning',
            text: $transferes > 0
                ? __(':n courrier(s) transféré(s) au service :nom - en attente de son acceptation.', ['n' => $transferes, 'nom' => $service->nom])
                : __('Aucun courrier sélectionné n\'a pu être transféré.'),
        );
    }

    // Liste des dossiers accessibles à l'utilisateur, comme sur la page des dossiers.
    #[Computed]
    public function dossiersAccessibles()
    {
        $user = Auth::user();

        // Ordre naturel : dates du calendrier, « 2 » avant « 10 ».
        return DossierClassement::trierParNom(DossierClassement::query()
            ->when(! $user->hasPrivilege('dossiers_classement.gerer_tout'), fn ($q) => $q->where(fn ($q) => $q
                ->where('cree_par_id', $user->id)
                ->orWhere('responsable_id', $user->id)
                ->orWhereHas('utilisateursAutorises', fn ($q) => $q->where('users.id', $user->id))))
            ->get());
    }

    // Ouvre le classement à quiconque a accès à au moins un dossier, la vérification réelle se faisant courrier par courrier.
    #[Computed]
    public function peutClasserAuMoinsUnCourrier(): bool
    {
        // Exige aussi le privilège de classer.
        return Auth::user()->hasPrivilege('courriers.classer') && $this->dossiersAccessibles->isNotEmpty();
    }

    // Classe les courriers cochés dans le dossier choisi, après avoir revérifié le dossier et chaque courrier.
    public function classerSelection(DossierClassementService $service): void
    {
        $utilisateur = Auth::user();
        $dossier = $this->dossiersAccessibles->firstWhere('id', $this->dossierChoisi);

        if (! $dossier) {
            $this->addError('dossierChoisi', __('Choisissez un dossier.'));

            return;
        }

        $classes = 0;

        foreach (Courrier::query()->whereIn('id', $this->selectionnes)->get() as $courrier) {
            if (! $utilisateur->can('classer', $courrier)) {
                continue;
            }

            $service->classer($courrier, $dossier, $utilisateur);
            $classes++;
        }

        $this->selectionnes = [];
        $this->reset('dossierChoisi');
        unset($this->resultats);

        Flux::toast(
            variant: $classes > 0 ? 'success' : 'warning',
            text: $classes > 0
                ? __(':n courrier(s) classé(s) dans « :nom ».', ['n' => $classes, 'nom' => $dossier->nom])
                : __('Aucun courrier sélectionné n\'a pu être classé.'),
        );
    }

    // ===== Responsable : accepter ou signer plusieurs courriers à la fois (demande du 2026-12-03) =====

    // Montre les raccourcis et les actions groupées à qui peut accepter les transferts ou signer des décharges ; chaque courrier est revérifié.
    #[Computed]
    public function peutDeciderDesTransferts(): bool
    {
        return $this->peutAccepterDesTransferts || $this->peutSignerDesDecharges;
    }

    // Le chef qui a le privilège d'accepter, ou le représentant d'un chef qui l'a.
    #[Computed]
    public function peutAccepterDesTransferts(): bool
    {
        $user = Auth::user();

        return $user->hasPrivilege('courriers.accepter_transfert')
            || Service::with('responsable')->whereIn('id', $user->idsServicesRepresentes())->get()
                ->contains(fn (Service $service) => $service->responsable?->hasPrivilege('courriers.accepter_transfert'));
    }

    #[Computed]
    public function peutSignerDesDecharges(): bool
    {
        return Auth::user()->hasPrivilege('courriers.signer_decharge');
    }

    // Courriers transférés à une entité que je dirige (ou dont je remplace le chef), en attente de mon acceptation.
    private function filtreAAccepter(Builder $requete): Builder
    {
        return $requete->where('statut', 'en_cours_de_transfert')
            ->whereIn('service_id', Auth::user()->idsServicesDiriges());
    }

    // Décharges qui attendent une signature de quelqu'un de mon entité (mêmes règles que CourrierPolicy::signerReceptionOriginal).
    private function filtreASigner(Builder $requete): Builder
    {
        $moi = Auth::user();

        return $requete->whereHas('dernierTransfert', fn ($t) => $t
            ->where('statut', TransfertService::ACCEPTE)
            ->whereNull('reception_signee_le')
            ->whereIn('service_id', $moi->idsServicesDechargeables())
            ->where(fn ($w) => $w->whereNull('transfere_par_id')->orWhere('transfere_par_id', '!=', $moi->id))
            ->where(fn ($w) => $w->whereNull('original_remis_par_id')->orWhere('original_remis_par_id', '!=', $moi->id)));
    }

    /** @return array{accepter: int, signer: int} nombre de courriers qui m'attendent */
    #[Computed]
    public function aDecider(): array
    {
        if (! $this->peutDeciderDesTransferts) {
            return ['accepter' => 0, 'signer' => 0];
        }

        return [
            'accepter' => $this->peutAccepterDesTransferts ? $this->filtreAAccepter($this->portee())->count() : 0,
            'signer' => $this->peutSignerDesDecharges ? $this->filtreASigner($this->portee())->count() : 0,
        ];
    }

    // Raccourci : affiche les courriers à accepter, les originaux à signer, ou de nouveau tous les courriers.
    public function voirADecider(string $quoi): void
    {
        $this->statut = match ($quoi) {
            'accepter' => 'en_cours_de_transfert',
            'signer' => self::STATUT_ORIGINAUX_A_SIGNER,
            default => '',
        };
        $this->selectionnes = [];
        $this->resetPage();
    }

    // Accepte en une fois les courriers cochés qui sont transférés à mon service et encore en attente.
    public function accepterSelection(WorkflowService $workflow): void
    {
        $moi = Auth::user();
        $acceptes = 0;

        foreach (Courrier::query()->whereIn('id', $this->selectionnes)->where('statut', 'en_cours_de_transfert')->with('service')->get() as $courrier) {
            if (! $moi->can('accepterTransfert', $courrier)) {
                continue;
            }

            try {
                $workflow->accepterTransfert($courrier, $moi);
                $acceptes++;
            } catch (RuntimeException $e) {
                report($e);
            }
        }

        $this->selectionnes = [];
        unset($this->resultats, $this->aDecider);

        Flux::modal('accepter-selection-modal')->close();
        Flux::toast(
            variant: $acceptes > 0 ? 'success' : 'warning',
            text: $acceptes > 0
                ? __(':n courrier(s) accepté(s) - l\'accueil est prévenu qu\'il peut vous remettre les originaux.', ['n' => $acceptes])
                : __('Aucun courrier sélectionné n\'était en attente de votre acceptation.'),
        );
    }

    // Signe en une fois la réception des originaux cochés déjà remis par l'accueil : une décharge signée par courrier.
    public function signerSelection(WorkflowService $workflow): void
    {
        $moi = Auth::user();
        $signes = 0;

        foreach (Courrier::query()->whereIn('id', $this->selectionnes)->with('dernierTransfert.service')->get() as $courrier) {
            if (! $moi->can('signerReceptionOriginal', $courrier)) {
                continue;
            }

            try {
                $workflow->signerReceptionOriginal($courrier, $moi);
                $signes++;
            } catch (RuntimeException $e) {
                report($e);
            }
        }

        $this->selectionnes = [];
        unset($this->resultats, $this->aDecider);

        Flux::modal('signer-selection-modal')->close();
        Flux::toast(
            variant: $signes > 0 ? 'success' : 'warning',
            text: $signes > 0
                ? __(':n réception(s) signée(s) - votre nom figure sur chaque décharge.', ['n' => $signes])
                : __('Aucune décharge sélectionnée n\'attendait de signature de votre entité.'),
        );
    }

    // Revient à la première page quand un filtre change, sauf pour les champs de la fenêtre de transfert.
    public function updated($nom): void
    {
        if ($nom !== 'page' && ! in_array($nom, ['siteSelectionneId', 'directionSelectionneeId', 'departementSelectionneId', 'uniteSelectionneeId'], true)) {
            $this->resetPage();
        }
    }

    public function reinitialiser(): void
    {
        $this->reset('numero', 'objet', 'expediteur', 'contenu', 'typeDocument', 'confidentialite', 'dateDebut', 'dateFin', 'serviceId', 'statut', 'sens', 'priorite', 'periode', 'q');
        $this->resetPage();
    }

    public function ouvrirApercu(int $courrierId): void
    {
        $this->courrierApercuId = $courrierId;
    }

    public function trierPar(string $colonne): void
    {
        if (! in_array($colonne, self::COLONNES_TRIABLES, true)) {
            return;
        }

        if ($this->tri === $colonne) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->tri = $colonne;
            $this->direction = 'asc';
        }

        $this->resetPage();
    }

    #[Computed]
    public function services()
    {
        return Service::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom']);
    }

    // Recharge et réautorise le courrier à chaque affichage.
    #[Computed]
    // Affiche toujours le panneau avec le premier courrier de la page par défaut.
    public function courrierApercu(): ?Courrier
    {
        // Recharge le premier courrier avec ses pièces jointes, que le panneau a besoin d'afficher.
        $id = $this->courrierApercuId ?? $this->resultats->first()?->id;

        if ($id === null) {
            return null;
        }

        $courrier = Courrier::query()->with(['service', 'piecesJointes'])->find($id);

        if ($courrier === null || Auth::user()->cannot('view', $courrier)) {
            return null;
        }

        return $courrier;
    }

    // Limite des courriers à ce que l'utilisateur peut voir.
    private function portee(): Builder
    {
        return Courrier::query()->visiblePar(Auth::user());
    }

    // Transforme une période préréglée en deux dates, ou en rien si aucune ne correspond.
    private function periodeVersDates(): array
    {
        return match ($this->periode) {
            'aujourd_hui' => [now()->startOfDay(), now()->endOfDay()],
            'cette_semaine' => [now()->startOfWeek(), now()->endOfWeek()],
            'ce_mois' => [now()->startOfMonth(), now()->endOfMonth()],
            'cette_annee' => [now()->startOfYear(), now()->endOfYear()],
            default => [null, null],
        };
    }

    // Transforme la saisie en requête de recherche par mots entiers, en neutralisant les opérateurs et les mots trop courts.
    public static function requeteBooleenne(string $texte): ?string
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $texte, $mots);

        $termes = array_filter($mots[0], fn (string $mot) => mb_strlen($mot) >= 3);

        return $termes === [] ? null : implode(' ', array_map(fn (string $mot) => '+'.$mot.'*', $termes));
    }

    // Cherche le terme dans la référence, l'objet, l'expéditeur et, si l'utilisateur y a droit, dans le texte du document.
    private function rechercheLarge(Builder $q, string $terme): Builder
    {
        $q->where('numero_reference', 'like', "%{$terme}%")
            ->orWhere('objet', 'like', "%{$terme}%")
            ->orWhere('expediteur_nom', 'like', "%{$terme}%")
            ->orWhere('expediteur_organisation', 'like', "%{$terme}%");

        if ($this->peutRechercherContenu) {
            $q->orWhere(fn ($c) => $this->filtrerParContenu($c, $terme));
        }

        return $q;
    }

    // Cherche dans le texte du document sans montrer un courrier transféré mais pas encore accepté au service destinataire.
    private function filtrerParContenu(Builder $q, string $terme): Builder
    {
        $booleen = $q->getConnection()->getDriverName() === 'mysql' ? self::requeteBooleenne($terme) : null;

        return $q
            ->where(fn ($q) => $booleen !== null
                ? $q->whereFullText('texte_ocr', $booleen, ['mode' => 'boolean'])
                : $q->where('texte_ocr', 'like', "%{$terme}%"))
            ->unless(Auth::user()->hasPrivilege('courriers.voir_tout'), fn ($q) => $q->where(fn ($q) => $q
                ->where('statut', '!=', 'en_cours_de_transfert')
                ->orWhereHas('historiques', fn ($q) => $q->where('action', 'creation')->where('auteur_id', Auth::id()))
                ->orWhereHas('dernierTransfert', fn ($q) => $q->where('transfere_par_id', Auth::id()))));
    }

    // Pagination des courriers visibles par l'utilisateur en chargeant leurs relations à l'avance.
    #[Computed]
    public function resultats()
    {
        [$periodeDebut, $periodeFin] = $this->periodeVersDates();

        return $this->portee()
            // Fait chercher les deux barres de recherche dans la référence, l'objet, l'expéditeur et le contenu du document.
            ->when($this->q !== '', fn ($query) => $query->where(fn ($w) => $this->rechercheLarge($w, $this->q)))
            ->when($this->numero !== '', fn ($query) => $query->where(fn ($w) => $this->rechercheLarge($w, $this->numero)))
            ->when($this->objet !== '', fn ($q) => $q->where('objet', 'like', "%{$this->objet}%"))
            ->when($this->expediteur !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('expediteur_nom', 'like', "%{$this->expediteur}%")
                ->orWhere('expediteur_organisation', 'like', "%{$this->expediteur}%")))
            // Utilise la recherche plein texte de MySQL en mode booléen, avec un simple LIKE pour les tests, et ignore la recherche dans le contenu sans le privilège.
            ->when($this->contenu !== '' && $this->peutRechercherContenu, fn ($q) => $this->filtrerParContenu($q, $this->contenu))
            ->when($this->typeDocument !== '', fn ($q) => $q->where('type_document', 'like', "%{$this->typeDocument}%"))
            ->when($this->confidentialite !== '', fn ($q) => $q->where('confidentialite', $this->confidentialite))
            ->when($this->priorite !== '', fn ($q) => $q->where('priorite', $this->priorite))
            ->when($this->dateDebut !== '', fn ($q) => $q->whereDate('date_mouvement', '>=', $this->dateDebut))
            ->when($this->dateFin !== '', fn ($q) => $q->whereDate('date_mouvement', '<=', $this->dateFin))
            ->when($periodeDebut && $periodeFin, fn ($q) => $q->whereBetween('date_mouvement', [$periodeDebut, $periodeFin]))
            ->when($this->serviceId, fn ($q) => $q->where('service_id', $this->serviceId))
            // Regroupe tous les statuts encore en circuit.
            ->when($this->statut === self::STATUT_ACTIFS, fn ($q) => $q->whereIn('statut', WorkflowService::statutsActifs()))
            ->when($this->statut === self::STATUT_ORIGINAUX_A_SIGNER, fn ($q) => $this->filtreASigner($q))
            ->when($this->statut !== '' && ! in_array($this->statut, [self::STATUT_ACTIFS, self::STATUT_ORIGINAUX_A_SIGNER], true), fn ($q) => $q->where('statut', $this->statut))
            ->when($this->sens !== '', fn ($q) => $q->where('sens', $this->sens))
            ->with('service')
            // Revalide la colonne de tri reçue du navigateur avant de l'utiliser.
            ->orderBy(
                in_array($this->tri, self::COLONNES_TRIABLES, true) ? $this->tri : 'date_mouvement',
                $this->direction === 'asc' ? 'asc' : 'desc',
            )
            // Affiche 10 courriers par page.
            ->paginate(10);
    }

    // Calcule des cartes de chiffres chacune réservée à son propre privilège et jamais calculée sans lui.
    public const CARTES = PortefeuilleCourriers::CARTES;

    // Partage le calcul avec la page « Statistiques ».
    #[Computed]
    public function statistiques(): array
    {
        return app(PortefeuilleCourriers::class)->cartes(Auth::user());
    }

    // Extrait un passage autour du terme trouvé dans le texte du document, pour montrer pourquoi le courrier est remonté.
    #[Computed]
    public function peutRechercherContenu(): bool
    {
        return Auth::user()->hasPrivilege('courriers.voir_texte_ocr');
    }

    // Revérifie le droit de voir le texte de ce courrier précis, car Livewire le charge sans passer par les règles d'accès.
    public function extraitTexteOcr(Courrier $courrier): ?string
    {
        if ($this->contenu === '' || blank($courrier->texte_ocr) || Auth::user()->cannot('voirTexteOcr', $courrier)) {
            return null;
        }

        $position = mb_stripos($courrier->texte_ocr, $this->contenu);

        if ($position === false) {
            return null;
        }

        $debut = max(0, $position - 60);
        $extrait = trim(mb_substr($courrier->texte_ocr, $debut, 120 + mb_strlen($this->contenu)));

        return ($debut > 0 ? '…' : '').$extrait.(mb_strlen($courrier->texte_ocr) > $debut + mb_strlen($extrait) ? '…' : '');
    }

    // Recharge la liste quand une notification arrive en direct.
    #[On('notifications-mises-a-jour')]
    public function actualiserEnDirect(): void {}

    public function render()
    {
        return view('frontend::courrierList');
    }
}
