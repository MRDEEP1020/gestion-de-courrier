<?php

namespace App\Livewire\Backend;

use App\Concerns\AjoutPiecesJointes;
use App\Concerns\RangementScansLocaux;
use App\Jobs\IndexCourrierJob;
use App\Jobs\ProcessDocumentOcr;
use App\Jobs\ReplicateFichierJob;
use App\Livewire\Backend\Forms\CourrierForm;
use App\Models\Courrier;
use App\Models\CourrierBrouillon;
use App\Models\CourrierHistorique;
use App\Models\OrganizationUnit;
use App\Models\Service;
use App\Models\User;
use App\Services\BrouillonScanService;
use App\Services\ClassificationService;
use App\Services\NumeroReferenceGenerator;
use App\Services\PieceJointeService;
use App\Services\WorkflowService;
use Carbon\Carbon;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use RuntimeException;
use Throwable;

#[Title('Enregistrement d\'un courrier')]
class RegistrationForm extends Component
{
    // Permet d'ajouter plusieurs pièces jointes au courrier.
    use AjoutPiecesJointes;
    // Range les scans sur le poste.
    use RangementScansLocaux;
    use WithFileUploads;
    use WithPagination;

    // Enregistre un courrier entrant ou sortant.

    public CourrierForm $form;

    // Document déposé par le dossier surveillé, rempli par le script de surveillance et jamais directement par l'agent.
    public $document = null;

    // Fichiers choisis avec le bouton « Importer », vidés après chaque import.
    public array $documentsImportes = [];

    // Autres documents scannés du même courrier, qui deviennent des pièces jointes à l'enregistrement.
    public array $brouillonsSupplementairesIds = [];

    // Limite le nombre de documents, comme pour les pièces jointes.
    private const MAX_DOCUMENTS_SCANNES = 10;

    public ?string $derniereReference = null;

    public ?int $derniereCourrierId = null;

    // Identifiant du brouillon scanné, reçu depuis la page de scan, 0 quand il n'y en a pas.
    #[Url]
    public int $brouillonId = 0;

    // Identifiant de l'agent connecté, utilisé pour écouter son canal privé.
    public int $agentId = 0;

    // Indique à la vue de rappeler à l'agent de vérifier les champs remplis automatiquement.
    public bool $champsProposesAutomatiquement = false;

    // Indicateur propre au mode de réception, qui a toujours une valeur par défaut.
    public bool $modeReceptionProposeAutomatiquement = false;

    // Bascule sur un champ libre quand le type proposé par le classement n'est pas dans la liste.
    public bool $typeDocumentPersonnalise = false;

    // Garde l'objet proposé par l'OCR pour pouvoir l'écraser quand le courrier devient confidentiel.
    public ?string $objetProposeParOcr = null;

    // Commentaire libre facultatif, rattaché à l'entrée d'historique de création.
    public string $commentaire = '';

    // Référence externe du correspondant, saisie à la main et visible seulement pour un sinistre.
    public ?string $referenceExterne = null;

    // Choisit le service par une cascade site, département, service, pour un courrier sortant.
    public ?int $siteSelectionneId = null;

    // Niveau Direction facultatif, comme le site.
    public ?int $directionSelectionneeId = null;

    public ?int $departementSelectionneId = null;

    public ?int $uniteSelectionneeId = null;

    // Bascule entre le formulaire normal et le formulaire confidentiel, qui réutilise les mêmes champs.
    public bool $modeConfidentiel = false;

    // Destinataire du pli confidentiel, sous la forme « user-id » ou « service-id ».
    public ?string $destinataireChoix = null;

    public function mount(): void
    {
        $this->authorize('create', Courrier::class);

        $this->agentId = (int) Auth::id();

        // Vérifie le droit dès l'ouverture, pour qu'un accès direct sans privilège reste refusé.
        if (request()->routeIs('courriers.confidentiel')) {
            $this->authorize('creerConfidentiel', Courrier::class);
            $this->activerModeConfidentiel();
        }

        // Refuse l'accès si le brouillon appartient à quelqu'un d'autre.
        if (! $this->modeConfidentiel && ($brouillon = $this->brouillon)) {
            $this->appliquerBrouillon($brouillon);
        }

        $this->typeDocumentPersonnalise = $this->form->type_document !== ''
            && ! in_array($this->form->type_document, CourrierForm::typesDocument(), true);
    }

    // Passe d'un mode à l'autre en effaçant l'état qui n'a plus sa place dans l'autre.
    public function basculerModeConfidentiel(bool $confidentiel): void
    {
        if ($confidentiel) {
            $this->authorize('creerConfidentiel', Courrier::class);
            $this->activerModeConfidentiel();

            return;
        }

        $this->modeConfidentiel = false;
        $this->reset('destinataireChoix');
        $this->form->confidentialite = 1;
    }

    // Remet à zéro l'état du scan quand on passe en mode confidentiel.
    private function activerModeConfidentiel(): void
    {
        $this->modeConfidentiel = true;
        $this->reset('brouillonId', 'document', 'documentsImportes', 'brouillonsSupplementairesIds', 'piecesJointes', 'nouvellesPiecesJointes', 'champsProposesAutomatiquement', 'modeReceptionProposeAutomatiquement');
        unset($this->brouillon, $this->brouillonsEnAttente, $this->brouillonsSupplementaires);

        if ($this->form->confidentialite < 2) {
            $this->form->confidentialite = 2;
        }

        // Pré-remplit la date du jour sans écraser une date déjà saisie.
        if ($this->form->date_mouvement === '') {
            $this->form->date_mouvement = now()->format('Y-m-d');
        }
    }

    // Vérifie le droit avant de lister les destinataires, car la méthode s'exécute même si le bloc est masqué.
    #[Computed]
    public function destinatairesTransfert()
    {
        $this->authorize('creerConfidentiel', Courrier::class);

        return Auth::user()->destinatairesTransfert()->orderBy('name')->get(['users.id', 'users.name']);
    }

    // Liste les services que l'utilisateur peut adresser directement.
    #[Computed]
    public function servicesTransfert()
    {
        $this->authorize('creerConfidentiel', Courrier::class);

        return Auth::user()->destinatairesTransfertServices()->orderBy('nom')->get(['services.id', 'services.nom']);
    }

    // Passe du choix « Autre » de la liste au champ libre.
    public function updatedFormTypeDocument(string $valeur): void
    {
        if ($valeur === '__autre__') {
            $this->typeDocumentPersonnalise = true;
            $this->form->type_document = '';
        }
    }

    // Revient à la liste et vide la saisie libre.
    public function choisirTypeDocumentDansLaListe(): void
    {
        $this->typeDocumentPersonnalise = false;
        $this->form->type_document = '';
    }

    // Remplit automatiquement le formulaire depuis le texte du brouillon, sans jamais écraser un choix de l'agent.
    private function preremplirDepuisBrouillon(CourrierBrouillon $brouillon): void
    {
        if ($brouillon->ocr_statut !== 'reussi' || blank($brouillon->texte_ocr)) {
            return;
        }

        if ($objet = ProcessDocumentOcr::extraireObjet($brouillon->texte_ocr)) {
            $this->form->objet = $objet;
            $this->objetProposeParOcr = $objet;
            $this->champsProposesAutomatiquement = true;
        }

        if ($destinataire = ProcessDocumentOcr::extraireDestinataire($brouillon->texte_ocr)) {
            $this->form->destinataire = $destinataire;
            $this->champsProposesAutomatiquement = true;
        }

        if ($organisation = ProcessDocumentOcr::extraireExpediteurOrganisation($brouillon->texte_ocr)) {
            $this->form->expediteur_organisation = $organisation;
            $this->champsProposesAutomatiquement = true;
        }

        if ($telephone = ProcessDocumentOcr::extraireExpediteurTelephone($brouillon->texte_ocr)) {
            $this->form->expediteur_telephone = $telephone;
            $this->champsProposesAutomatiquement = true;
        }

        if ($email = ProcessDocumentOcr::extraireExpediteurEmail($brouillon->texte_ocr)) {
            $this->form->expediteur_email = $email;
            $this->champsProposesAutomatiquement = true;
        }

        if ($adresse = ProcessDocumentOcr::extraireExpediteurAdresse($brouillon->texte_ocr)) {
            $this->form->expediteur_adresse = $adresse;
            $this->champsProposesAutomatiquement = true;
        }

        if ($rc = ProcessDocumentOcr::extraireExpediteurRc($brouillon->texte_ocr)) {
            $this->form->expediteur_rc = $rc;
            $this->champsProposesAutomatiquement = true;
        }

        if ($niu = ProcessDocumentOcr::extraireExpediteurNiu($brouillon->texte_ocr)) {
            $this->form->expediteur_niu = $niu;
            $this->champsProposesAutomatiquement = true;
        }

        if ($nom = ProcessDocumentOcr::extraireExpediteurNom($brouillon->texte_ocr)) {
            $this->form->expediteur_nom = $nom;
            $this->champsProposesAutomatiquement = true;
        }

        if ($modeReception = ProcessDocumentOcr::extraireModeReception($brouillon->texte_ocr)) {
            $this->form->mode_reception = $modeReception;
            $this->modeReceptionProposeAutomatiquement = true;
            $this->champsProposesAutomatiquement = true;
        }

        // Construit un courrier non enregistré avec le texte et l'objet extraits, pour que le classement s'appuie dessus.
        $proposition = app(ClassificationService::class)->classer(new Courrier([
            'texte_ocr' => $brouillon->texte_ocr,
            'ocr_statut' => $brouillon->ocr_statut,
            'objet' => $this->form->objet,
        ]));

        if ($proposition['service_id'] !== null) {
            $this->form->service_id = $proposition['service_id'];
            $this->preselectionnerCascadeDepuisService($proposition['service_id']);
            $this->champsProposesAutomatiquement = true;
        }

        if ($proposition['type_document'] !== null) {
            $this->form->type_document = $proposition['type_document'];
            $this->champsProposesAutomatiquement = true;
        }
    }

    // Propose les mêmes niveaux de cascade que sur la fiche d'un courrier.
    #[Computed]
    public function sitesDisponibles()
    {
        return OrganizationUnit::query()
            ->where('type', OrganizationUnit::TYPE_SITE)
            ->where('status', OrganizationUnit::STATUT_ACTIF)
            ->orderBy('name')
            ->get();
    }

    // Niveau Direction facultatif, enfant direct du site.
    #[Computed]
    public function directionsDisponibles()
    {
        return OrganizationUnit::enfantsActifsDe($this->siteSelectionneId, OrganizationUnit::TYPE_DIRECTION);
    }

    #[Computed]
    public function departementsDisponibles()
    {
        // Accepte une cascade sans site, et une direction facultative.
        return OrganizationUnit::niveauDepartementSous($this->directionSelectionneeId ?? $this->siteSelectionneId);
    }

    #[Computed]
    public function unitesDisponibles()
    {
        return OrganizationUnit::unitesSous($this->departementSelectionneId);
    }

    // Vide les niveaux dépendants quand un niveau change, et recalcule le service du formulaire.
    public function updatedSiteSelectionneId(): void
    {
        $this->reset('directionSelectionneeId', 'departementSelectionneId', 'uniteSelectionneeId');
        $this->resoudreServiceDepuisCascade();
    }

    public function updatedDirectionSelectionneeId(): void
    {
        $this->reset('departementSelectionneId', 'uniteSelectionneeId');
        $this->resoudreServiceDepuisCascade();
    }

    public function updatedDepartementSelectionneId(): void
    {
        $this->reset('uniteSelectionneeId');
        $this->resoudreServiceDepuisCascade();
    }

    public function updatedUniteSelectionneeId(): void
    {
        $this->resoudreServiceDepuisCascade();
    }

    // Retient le niveau le plus fin choisi, sans jamais retenir le site seul.
    private function resoudreServiceDepuisCascade(): void
    {
        $noeudId = $this->uniteSelectionneeId ?: $this->departementSelectionneId ?: $this->directionSelectionneeId;

        $this->form->service_id = $noeudId ? OrganizationUnit::whereKey($noeudId)->value('service_id') : null;
    }

    // Retrouve la cascade à partir du service proposé, ou la laisse vide.
    private function preselectionnerCascadeDepuisService(int $serviceId): void
    {
        $selection = OrganizationUnit::selectionCascade(OrganizationUnit::where('service_id', $serviceId)->first());

        $this->siteSelectionneId = $selection['site'];
        $this->directionSelectionneeId = $selection['direction'];
        $this->departementSelectionneId = $selection['departement'];
        $this->uniteSelectionneeId = $selection['unite'];
    }

    // Recharge et réautorise le brouillon à chaque requête à partir de son identifiant.
    #[Computed]
    public function brouillon(): ?CourrierBrouillon
    {
        if ($this->brouillonId === 0) {
            return null;
        }

        $brouillon = CourrierBrouillon::find($this->brouillonId);

        if ($brouillon === null) {
            return null;
        }

        $this->authorize('utiliser', $brouillon);

        return $brouillon;
    }

    // Applique la date et le pré-remplissage d'un brouillon, y compris quand l'OCR se termine après l'ouverture.
    private function appliquerBrouillon(CourrierBrouillon $brouillon): void
    {
        // Propose la date du jour comme date de réception, que l'agent corrige si besoin.
        $this->form->date_mouvement = self::dateDepuisTampon($brouillon->numero_tampon_detecte)
            ?? now()->format('Y-m-d');

        $this->preremplirDepuisBrouillon($brouillon);
    }

    // Liste les brouillons en attente, tous pour qui a le privilège, et toujours ceux du dossier surveillé, avec une pagination à part.
    #[Computed]
    public function brouillonsEnAttente()
    {
        $peutTout = Auth::user()->hasPrivilege('brouillons.utiliser_tout');

        return CourrierBrouillon::query()
            ->when(
                $peutTout,
                fn ($q) => $q->with('creePar:id,name'),
                fn ($q) => $q->where(fn ($q) => $q->where('cree_par_id', Auth::id())
                    ->orWhere('source', CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE)),
            )
            // Écarte un brouillon déjà finalisé, dont le fichier a été déplacé.
            ->whereNull('finalise_le')
            ->when($this->brouillonId, fn ($q) => $q->whereKeyNot($this->brouillonId))
            ->when($this->brouillonsSupplementairesIds, fn ($q) => $q->whereKeyNot($this->brouillonsSupplementairesIds))
            ->latest()
            ->paginate(10, ['id', 'nom_original', 'ocr_statut', 'created_at', 'cree_par_id'], 'brouillonsPage');
    }

    // Importe un scan arrivé dans le dossier surveillé, sans notification, et rafraîchit la liste des brouillons.
    public function numeriserAutomatique(): array
    {
        $this->authorize('create', Courrier::class);

        // Refuse de scanner un pli confidentiel, même si la requête est forgée.
        if ($this->modeConfidentiel) {
            return [];
        }

        $this->validate(['document' => BrouillonScanService::reglesValidation(ScanForm::resolutionMinimale())]);

        // Avec OCR_NAVIGATEUR, le navigateur de l'agent lit le scan : le serveur n'en lance pas la lecture.
        $ocrNavigateur = (bool) config('services.ocr.navigateur');
        $brouillon = app(BrouillonScanService::class)->creer($this->document, CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE, $ocrNavigateur);

        $this->reset('document');
        unset($this->brouillonsEnAttente);

        return [
            'brouillonId' => $brouillon->id,
            'nomOriginal' => $brouillon->nom_original,
            'ocrNavigateur' => $ocrNavigateur,
        ];
    }

    // Importe à la main un ou plusieurs fichiers, dont le premier devient le document principal.
    public function importerFichier(): void
    {
        $this->authorize('create', Courrier::class);

        // Refuse aussi en mode confidentiel, comme plus haut.
        if ($this->modeConfidentiel) {
            return;
        }

        $this->resetErrorBag('documentsImportes');

        $validateur = Validator::make(
            ['documents' => $this->documentsImportes],
            [
                'documents' => ['required', 'array', 'max:'.max(0, self::MAX_DOCUMENTS_SCANNES - $this->nombreDocumentsScannes())],
                'documents.*' => BrouillonScanService::reglesValidation(ScanForm::resolutionMinimale()),
            ],
            ['documents.max' => __(':n documents au maximum par courrier.', ['n' => self::MAX_DOCUMENTS_SCANNES])],
            ['documents' => __('fichier'), 'documents.*' => __('fichier')],
        );

        if ($validateur->fails()) {
            $this->reset('documentsImportes');
            $this->addError('documentsImportes', $validateur->errors()->first());

            return;
        }

        $service = app(BrouillonScanService::class);
        $principal = null;

        foreach ($this->documentsImportes as $fichier) {
            $brouillon = $service->creer($fichier, CourrierBrouillon::SOURCE_MANUEL);

            if ($this->brouillonId === 0) {
                $this->brouillonId = $brouillon->id;
                $principal = $brouillon;
            } else {
                $this->brouillonsSupplementairesIds[] = $brouillon->id;
            }
        }

        $this->reset('documentsImportes');
        unset($this->brouillon, $this->brouillonsEnAttente, $this->brouillonsSupplementaires);

        if ($principal) {
            $this->preremplirDepuisBrouillon($principal);
            $this->typeDocumentPersonnalise = $this->form->type_document !== ''
                && ! in_array($this->form->type_document, CourrierForm::typesDocument(), true);
        }
    }

    // Recharge et réautorise les brouillons à chaque requête, dans l'ordre choisi par l'agent.
    #[Computed]
    public function brouillonsSupplementaires(): Collection
    {
        if ($this->brouillonsSupplementairesIds === []) {
            return collect();
        }

        $ordre = array_map('intval', $this->brouillonsSupplementairesIds);

        $brouillons = CourrierBrouillon::whereKey($ordre)
            ->whereNull('finalise_le')
            ->get()
            ->sortBy(fn (CourrierBrouillon $brouillon) => array_search($brouillon->id, $ordre, true))
            ->values();

        foreach ($brouillons as $brouillon) {
            $this->authorize('utiliser', $brouillon);
        }

        return $brouillons;
    }

    private function nombreDocumentsScannes(): int
    {
        return ($this->brouillonId !== 0 ? 1 : 0) + count($this->brouillonsSupplementairesIds);
    }

    // Joint au courrier en cours un document déjà scanné et en attente.
    public function joindreBrouillon(int $id): void
    {
        $this->authorize('create', Courrier::class);

        if ($this->modeConfidentiel || $this->brouillonId === 0 || $id === $this->brouillonId
            || in_array($id, array_map('intval', $this->brouillonsSupplementairesIds), true)) {
            return;
        }

        $this->resetErrorBag('documentsImportes');

        if ($this->nombreDocumentsScannes() >= self::MAX_DOCUMENTS_SCANNES) {
            $this->addError('documentsImportes', __(':n documents au maximum par courrier.', ['n' => self::MAX_DOCUMENTS_SCANNES]));

            return;
        }

        $brouillon = CourrierBrouillon::whereKey($id)->whereNull('finalise_le')->first();

        if ($brouillon === null) {
            $this->addError('documentsImportes', __('Ce document scanné n\'est plus disponible.'));
            unset($this->brouillonsEnAttente);

            return;
        }

        $this->authorize('utiliser', $brouillon);

        $this->brouillonsSupplementairesIds[] = $brouillon->id;
        unset($this->brouillonsEnAttente, $this->brouillonsSupplementaires);
    }

    // Retire le document de ce courrier seulement, il reste en attente.
    public function retirerBrouillon(int $id): void
    {
        $this->brouillonsSupplementairesIds = array_values(array_filter(
            $this->brouillonsSupplementairesIds,
            fn ($autre) => (int) $autre !== $id,
        ));
        $this->resetErrorBag('documentsImportes');
        unset($this->brouillonsEnAttente, $this->brouillonsSupplementaires);
    }

    // Fait d'un document supplémentaire le document principal, l'ancien restant joint.
    public function utiliserCommePrincipal(int $id): void
    {
        if (! in_array($id, array_map('intval', $this->brouillonsSupplementairesIds), true)) {
            return;
        }

        $brouillon = CourrierBrouillon::whereKey($id)->whereNull('finalise_le')->first();

        if ($brouillon === null) {
            $this->retirerBrouillon($id);

            return;
        }

        $this->authorize('utiliser', $brouillon);

        $autres = array_values(array_filter($this->brouillonsSupplementairesIds, fn ($autre) => (int) $autre !== $id));

        if ($this->brouillonId !== 0) {
            array_unshift($autres, $this->brouillonId);
        }

        $this->brouillonsSupplementairesIds = $autres;
        $this->brouillonId = $brouillon->id;
        unset($this->brouillon, $this->brouillonsEnAttente, $this->brouillonsSupplementaires);
        $this->resetErrorBag('brouillonId');

        $this->appliquerBrouillon($brouillon);
        $this->typeDocumentPersonnalise = $this->form->type_document !== ''
            && ! in_array($this->form->type_document, CourrierForm::typesDocument(), true);
    }

    // Abandonne le document choisi sans le supprimer, il reste en attente.
    public function annulerDocument(): void
    {
        $this->reset('document');
        $this->brouillonId = 0;
        unset($this->brouillon, $this->brouillonsEnAttente);

        if ($this->brouillonsSupplementairesIds !== []) {
            $this->utiliserCommePrincipal((int) $this->brouillonsSupplementairesIds[0]);
        }
    }

    // Rafraîchit la liste et le bandeau quand l'OCR d'un des brouillons de l'agent est terminé.
    #[On('echo-private:App.Models.User.{agentId},.brouillon.ocr.termine')]
    // Se rafraîchit aussi quand le navigateur de cet agent vient de déposer le texte d'un scan (sans temps réel).
    #[On('ocr-navigateur-termine')]
    public function brouillonOcrTermine(): void
    {
        unset($this->brouillon, $this->brouillonsEnAttente);
        $this->resetErrorBag('brouillonId');

        // Réapplique le pré-remplissage pour que le brouillon ouvert se remplisse sans recharger la page.
        if ($brouillon = $this->brouillon) {
            $this->appliquerBrouillon($brouillon);
        }
    }

    // Impose un objet générique dès que le courrier devient confidentiel, sans écraser ce que l'agent a saisi.
    public function updatedFormConfidentialite(int $valeur): void
    {
        $objetEncoreBrut = $this->form->objet === $this->objetProposeParOcr;

        // Considère comme confidentiel tout niveau supérieur au plus bas.
        if ($valeur > 1 && (blank($this->form->objet) || $objetEncoreBrut)) {
            $this->form->objet = __('Correspondance confidentielle (non ouverte)');
        }
    }

    // Champs marqués « * » à l'étape « Informations » en plus des règles communes : à garder alignés avec la vue.
    public const OBLIGATOIRES_ETAPE_INFORMATIONS = [
        'expediteur_nom', 'expediteur_organisation', 'expediteur_telephone', 'expediteur_email',
        'expediteur_rc', 'expediteur_niu', 'destinataire',
    ];

    // Noms lisibles des champs dans les messages (« Le champ e-mail de l'expéditeur est obligatoire »).
    private const LIBELLES_CHAMPS = [
        'sens' => 'sens', 'date_mouvement' => 'date de réception', 'objet' => 'objet du courrier',
        'type_document' => 'type de document', 'sous_type_sinistre' => 'sous-type du sinistre',
        'mode_reception' => 'mode de réception', 'service_id' => 'service', 'priorite' => 'priorité',
        'confidentialite' => 'confidentialité', 'destinataire' => 'destinataire',
        'expediteur_nom' => 'nom de l\'expéditeur', 'expediteur_organisation' => 'organisation',
        'expediteur_telephone' => 'téléphone', 'expediteur_email' => 'e-mail de l\'expéditeur',
        'expediteur_adresse' => 'adresse', 'expediteur_rc' => 'RC', 'expediteur_niu' => 'NIU',
    ];

    // Valide les champs obligatoires avant de passer à l'étape suivante.
    public function validerEtapeInformations(): bool
    {
        $this->authorize('create', Courrier::class);

        $this->form->sous_type_sinistre = $this->form->sous_type_sinistre ?: null;

        // Règles communes du courrier, plus les champs marqués « * » à cette étape (facultatifs ailleurs, ex. modification).
        $regles = [];
        foreach ($this->form->rules() as $champ => $regle) {
            $regles['form.'.$champ] = $regle;
        }
        foreach (self::OBLIGATOIRES_ETAPE_INFORMATIONS as $champ) {
            $regles['form.'.$champ] = ['required', ...array_filter((array) ($regles['form.'.$champ] ?? []), fn ($r) => $r !== 'nullable')];
        }

        $validateur = \Illuminate\Support\Facades\Validator::make(
            ['form' => $this->form->all()],
            $regles,
            [],
            collect(self::LIBELLES_CHAMPS)->mapWithKeys(fn ($libelle, $champ) => ['form.'.$champ => __($libelle)])->all(),
        );

        $this->resetErrorBag();

        if ($validateur->fails()) {
            // Affiche chaque message sous son champ, tous en même temps.
            $this->setErrorBag($validateur->errors());

            return false;
        }

        return true;
    }

    public function enregistrer(NumeroReferenceGenerator $generateur, PieceJointeService $pieceJointeService): void
    {
        $this->authorize('create', Courrier::class);

        // Bascule vers le chemin confidentiel, isolé dans sa propre méthode.
        if ($this->modeConfidentiel) {
            $this->enregistrerConfidentiel($generateur);

            return;
        }

        $brouillon = $this->brouillon;

        // Lit les brouillons avant de créer le courrier, pour qu'un refus ne laisse rien à moitié enregistré.
        $brouillonsSupplementaires = $this->brouillonsSupplementaires;

        // Refuse un brouillon dont l'OCR n'a pas fini, pour ne pas perdre son texte.
        if ($brouillon && in_array($brouillon->ocr_statut, ['non_traite', 'en_cours'], true)) {
            $this->addError('brouillonId', __('La numérisation de ce document est encore en cours - réessayez dans quelques instants.'));

            return;
        }

        // Convertit le choix vide du sélecteur en valeur nulle.
        $this->form->sous_type_sinistre = $this->form->sous_type_sinistre ?: null;

        // Efface la valeur saisie pour un sinistre quand le type n'en est plus un.
        if (! $this->form->estUnSinistre()) {
            $this->referenceExterne = null;
        }

        $data = $this->form->validate();
        $this->validate([
            ...$this->reglesPiecesJointes(),
            'commentaire' => ['nullable', 'string', 'max:500'],
            'referenceExterne' => ['nullable', 'string', 'max:255'],
        ]);
        $data['reference_externe'] = $this->referenceExterne;

        // Ne garde pas de service pour un courrier entrant, sauf un sinistre transféré automatiquement.
        if ($this->form->sens === 'entrant') {
            $data['service_id'] = null;
            $data['statut'] = 'en_attente_de_transfert';
        }

        $courrier = DB::transaction(function () use ($data, $generateur) {
            $courrier = Courrier::create([
                ...$data,
                'numero_reference' => $generateur->generer(),
            ]);

            // Enregistre la création dans l'historique.
            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => Auth::id(),
                'action' => 'creation',
                'commentaire' => $this->commentaire ?: null,
            ]);

            return $courrier;
        });

        // Lance le classement automatique en arrière-plan.
        IndexCourrierJob::dispatch($courrier)->onQueue('indexation');

        $avertissement = $brouillon ? $this->finaliserBrouillon($courrier, $brouillon) : null;

        // Attache les pièces jointes, sans qu'un fichier en échec annule le courrier.
        $echecs = $this->attacherPiecesJointes($courrier, $pieceJointeService)
            + $this->attacherBrouillonsSupplementaires($courrier, $brouillonsSupplementaires, $pieceJointeService);

        if ($echecs > 0) {
            $avertissement ??= __('Courrier enregistré, mais :n pièce(s) jointe(s) n\'ont pas pu être stockée(s) (stockage indisponible).', ['n' => $echecs]);
        }

        // Transfère le sinistre automatiquement une fois les fichiers rattachés.
        $serviceSinistre = $this->form->sens === 'entrant' && $this->form->estUnSinistre()
            ? $this->transfererSinistreAutomatiquement($courrier)
            : null;

        $this->derniereReference = $courrier->numero_reference;
        $this->derniereCourrierId = $courrier->id;

        $this->form->reset();
        // Remet à zéro les indicateurs du brouillon précédent pour le courrier suivant.
        $this->reset('piecesJointes', 'nouvellesPiecesJointes', 'documentsImportes', 'brouillonsSupplementairesIds', 'commentaire', 'champsProposesAutomatiquement', 'modeReceptionProposeAutomatiquement', 'typeDocumentPersonnalise', 'referenceExterne');
        $this->brouillonId = 0;
        unset($this->brouillon, $this->brouillonsEnAttente, $this->brouillonsSupplementaires);

        Flux::toast(
            variant: $avertissement ? 'warning' : 'success',
            text: $avertissement ?? ($serviceSinistre
                ? __('Courrier enregistré sous la référence :ref et transmis directement au service :service : il ne reste qu\'à remettre l\'original et signer la décharge.', ['ref' => $courrier->numero_reference, 'service' => $serviceSinistre->nom])
                : __('Courrier enregistré sous la référence :ref.', ['ref' => $courrier->numero_reference])),
        );

        // Prévient l'étape affichée de passer à la confirmation.
        $this->dispatch('courrier-enregistre');
    }

    // Ajoute les documents scannés supplémentaires comme pièces jointes et renvoie le nombre d'échecs.
    private function attacherBrouillonsSupplementaires(Courrier $courrier, Collection $brouillons, PieceJointeService $service): int
    {
        $echecs = 0;

        foreach ($brouillons as $brouillon) {
            try {
                $service->attacherDepuisBrouillon($courrier, $brouillon, (int) Auth::id());
            } catch (Throwable $e) {
                report($e);
                $echecs++;
            }
        }

        return $echecs;
    }

    // Transfère un sinistre au service proposé, ou le laisse à l'accueil si ce service est inactif ou sans responsable.
    private function transfererSinistreAutomatiquement(Courrier $courrier): ?Service
    {
        $proposition = app(ClassificationService::class)->classer($courrier->fresh());
        $service = $proposition['service_id'] ? Service::find($proposition['service_id']) : null;

        if ($service === null || ! $service->actif || $service->responsable_id === null) {
            return null;
        }

        try {
            app(WorkflowService::class)->transfererAuService($courrier->fresh(), $service, Auth::user(), accepteDirectement: true);
        } catch (RuntimeException $e) {
            report($e);

            return null;
        }

        return $service;
    }

    // Efface la confirmation précédente pour ne pas la réafficher à tort.
    public function nouveauCourrier(): void
    {
        $this->reset('derniereReference', 'derniereCourrierId');
    }

    // Enregistre un pli confidentiel par un chemin court, qui ne touche jamais aux documents ni aux brouillons.
    private function enregistrerConfidentiel(NumeroReferenceGenerator $generateur): void
    {
        $this->authorize('creerConfidentiel', Courrier::class);

        $data = $this->validate([
            'form.destinataire' => ['required', 'string', 'max:255'],
            'form.date_mouvement' => ['required', 'date'],
            'form.confidentialite' => ['required', 'integer', 'between:2,'.User::niveauConfidentialiteMax()],
        ])['form'];

        // Résout le destinataire côté serveur, un service passant par son responsable.
        [$type, $id] = array_pad(explode('-', (string) $this->destinataireChoix, 2), 2, null);
        $destinataire = null;
        $libelleDestinataire = null;

        if ($type === 'user') {
            $destinataire = Auth::user()->destinatairesTransfert()->where('users.id', (int) $id)->first();
            $libelleDestinataire = $destinataire?->name;
        } elseif ($type === 'service') {
            $service = Auth::user()->destinatairesTransfertServices()->where('services.id', (int) $id)->first();

            if ($service && $service->responsable_id === null) {
                $this->addError('destinataireChoix', __('Ce service n\'a pas de responsable désigné - impossible de lui adresser un pli directement.'));

                return;
            }

            $destinataire = $service?->responsable;
            $libelleDestinataire = $service ? __('service :nom (responsable : :resp)', ['nom' => $service->nom, 'resp' => $destinataire?->name]) : null;
        }

        if (! $destinataire) {
            $this->addError('destinataireChoix', __('Choisissez un destinataire.'));

            return;
        }

        $courrier = DB::transaction(function () use ($data, $generateur, $destinataire, $libelleDestinataire) {
            // Enregistre directement le courrier, sans service ni classement automatique.
            $courrier = Courrier::create([
                'numero_reference' => $generateur->generer(),
                'sens' => 'entrant',
                'date_mouvement' => $data['date_mouvement'],
                'destinataire' => $data['destinataire'],
                'objet' => __('Correspondance confidentielle (non ouverte)'),
                'type_document' => __('Correspondance confidentielle'),
                'mode_reception' => 'depot_physique',
                'service_id' => null,
                'statut' => 'enregistre',
                'confidentialite' => $data['confidentialite'],
                // Marque ce flux pour l'accès et la clôture par le destinataire.
                'confidentiel_direct' => true,
                'destinataire_transfert_id' => $destinataire->id,
            ]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => Auth::id(),
                'action' => 'creation',
                'commentaire' => null,
            ]);

            // Note l'envoi direct dans l'historique.
            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => Auth::id(),
                'action' => 'transfert',
                'commentaire' => "Courrier confidentiel envoyé directement à {$libelleDestinataire}",
            ]);

            return $courrier;
        });

        $this->derniereReference = $courrier->numero_reference;
        $this->derniereCourrierId = $courrier->id;

        $this->form->reset();
        $this->form->confidentialite = 2;
        $this->reset('destinataireChoix');

        Flux::toast(variant: 'success', text: __('Courrier confidentiel enregistré sous la référence :ref.', ['ref' => $courrier->numero_reference]));
    }

    // Déplace le document du brouillon vers son emplacement final et renvoie un avertissement en cas d'échec.
    private function finaliserBrouillon(Courrier $courrier, CourrierBrouillon $brouillon): ?string
    {
        // Verrouille le brouillon contre une double soumission.
        $verrouille = DB::transaction(function () use ($brouillon) {
            $ligne = CourrierBrouillon::whereKey($brouillon->id)->lockForUpdate()->first();

            if (! $ligne || $ligne->finalise_le !== null) {
                return null;
            }

            $ligne->update(['finalise_le' => now()]);

            return $ligne;
        });

        if ($verrouille === null) {
            // Ne refait rien si une autre requête a déjà finalisé le brouillon.
            return null;
        }

        $courrier->loadMissing('service');

        $extension = pathinfo($verrouille->fichier_path, PATHINFO_EXTENSION) ?: 'pdf';
        // Range le fichier en attente jusqu'à l'acceptation du service.
        $cheminFinal = sprintf(
            'courriers/%d/%s/%s.%s',
            now()->year,
            $courrier->segmentClassement(),
            $courrier->numero_reference,
            $extension,
        );

        try {
            Storage::disk('s3')->copy($verrouille->fichier_path, $cheminFinal);

            if (! Storage::disk('s3')->exists($cheminFinal)) {
                throw new RuntimeException('Copie du brouillon introuvable au chemin final après coup.');
            }

            Storage::disk('s3')->delete($verrouille->fichier_path);

            // Supprime la copie de secours du brouillon, devenue orpheline.
            if (filled(config('filesystems.disks.s3_backup.bucket')) && Storage::disk('s3_backup')->exists($verrouille->fichier_path)) {
                Storage::disk('s3_backup')->delete($verrouille->fichier_path);
            }

            $courrier->update([
                'fichier_path' => $cheminFinal,
                'brouillon_origine_id' => $verrouille->id,
                'texte_ocr' => $verrouille->texte_ocr,
                'ocr_statut' => $verrouille->ocr_statut,
                'ocr_confiance' => $verrouille->ocr_confiance,
                'ocr_traite_le' => now(),
                'numero_tampon_detecte' => $verrouille->numero_tampon_detecte,
            ]);

            // Enregistre la numérisation dans l'historique.
            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => Auth::id(),
                'action' => 'numerisation',
                'commentaire' => null,
            ]);

            // Réplique le fichier définitif vers le disque de secours.
            ReplicateFichierJob::dispatch($cheminFinal)->onQueue('replication');

            // Lance le classement automatique, puis de nouveau quand le texte OCR est prêt.
            if ($verrouille->ocr_statut === 'reussi') {
                IndexCourrierJob::dispatch($courrier->fresh())->onQueue('indexation');
            }

            $verrouille->delete();

            return null;
        } catch (Throwable $e) {
            report($e);

            // Garde le brouillon, récupérable à la main.
            return __('Courrier enregistré sous la référence :ref, mais le document scanné n\'a pas pu être rattaché - vous pouvez le re-numériser depuis la fiche.', ['ref' => $courrier->numero_reference]);
        }
    }

    // Associe les mois, abrégés ou en toutes lettres, à leur numéro.
    private const MOIS_FRANCAIS = [
        'janv' => 1, 'jan' => 1, 'janvier' => 1,
        'fevr' => 2, 'fev' => 2, 'feb' => 2, 'fevrier' => 2,
        'mars' => 3, 'mar' => 3,
        'avr' => 4, 'apr' => 4, 'avril' => 4,
        'mai' => 5, 'may' => 5,
        'juin' => 6, 'jun' => 6,
        'juil' => 7, 'jul' => 7, 'juillet' => 7,
        'aout' => 8, 'aug' => 8,
        'sept' => 9, 'sep' => 9, 'septembre' => 9,
        'oct' => 10, 'octobre' => 10,
        'nov' => 11, 'novembre' => 11,
        'dec' => 12, 'decembre' => 12,
    ];

    // Relit la date du tampon détectée par l'OCR pour pré-remplir le formulaire.
    private static function dateDepuisTampon(?string $numeroTampon): ?string
    {
        if ($numeroTampon === null) {
            return null;
        }

        if (! preg_match('/(\d{1,2})\s+([A-Za-zÉÛéû]{3,5})\W{0,3}(\d{2,4})/u', $numeroTampon, $m)) {
            return null;
        }

        [, $jour, $moisTexte, $annee] = $m;

        $mois = self::MOIS_FRANCAIS[mb_strtolower(Str::ascii($moisTexte))] ?? null;

        if ($mois === null) {
            return null;
        }

        if (mb_strlen($annee) === 2) {
            $annee = '20'.$annee;
        }

        // Vérifie la date avant de la construire, pour qu'un jour hors plage ne déborde pas sur le mois suivant.
        if (! checkdate($mois, (int) $jour, (int) $annee)) {
            return null;
        }

        try {
            return Carbon::createFromDate((int) $annee, $mois, (int) $jour)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    public function render()
    {
        return view('frontend::registrationForm');
    }
}
