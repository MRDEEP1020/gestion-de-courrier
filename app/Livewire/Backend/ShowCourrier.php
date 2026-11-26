<?php

namespace App\Livewire\Backend;

use App\Concerns\ChoixServiceCascade;
use App\Models\Courrier;
use App\Models\CourrierCommentaire;
use App\Models\CourrierConsultation;
use App\Models\CourrierHistorique;
use App\Models\DossierClassement;
use App\Models\EmpreinteFichier;
use App\Models\MotCle;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Notifications\CourrierNotification;
use App\Services\ClassificationService;
use App\Services\DossierClassementService;
use App\Services\SlaCalculatorService;
use App\Services\WorkflowService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

#[Title('Détail du courrier')]
class ShowCourrier extends Component
{
    // Choix du service destinataire du transfert, partagé avec Mes courriers et la liste.
    use ChoixServiceCascade;

    // Ne garde que l'identifiant du courrier, jamais le modèle complet. Verrouillé : le navigateur ne peut pas
    // le remplacer par celui d'un autre courrier (indispensable aussi pour l'accès limité d'un lien d'e-mail).
    #[\Livewire\Attributes\Locked]
    public int $courrierId;

    // Permet d'ouvrir la fiche directement sur un onglet donné, par exemple le circuit, depuis le lien.
    #[Url(as: 'onglet')]
    public string $ongletInitial = 'general';

    // Liste des onglets que la vue gère, avec « general » par défaut si la valeur reçue n'en fait pas partie.
    private const ONGLETS_VALIDES = ['general', 'pieces-jointes', 'circuit', 'historique', 'commentaires'];

    // Saisie manuelle d'une étiquette secondaire.
    public string $nouveauMotCle = '';

    // Champs simples du panneau Circuit, un identifiant et un motif selon l'action.
    public ?int $collaborateurSelectionne = null;

    // Choix dans la fenêtre « Affecter » : un collaborateur de la liste ou soi-même.
    public string $modeAffectation = 'collaborateur';

    // Motif obligatoire quand le service destinataire refuse un transfert.
    public string $motifRefusTransfert = '';

    // Unité à laquelle le responsable transmet le courrier, revérifiée avant d'agir.
    public ?int $uniteTransmissionId = null;

    // Un champ de motif par action, pour que deux formulaires affichés ensemble ne s'écrasent pas.
    public string $motifReaffectation = '';

    public string $motifRenvoi = '';

    public string $motifAttente = '';

    public string $motifRejet = '';

    // Message facultatif de la relance manuelle.
    public string $messageRelance = '';

    public string $commentaireCirculation = '';

    // Délai du chronomètre de traitement, fixé par le responsable à l'affectation puis modifiable avec un motif.
    public ?int $delaiValeur = null;

    public string $delaiUnite = 'jours';

    public string $motifDelai = '';

    // Dossier choisi dans la fenêtre « Classer dans un dossier », revérifié avant d'agir.
    public ?int $dossierAClasserId = null;

    // Utilisateur choisi dans la fenêtre « Émettre une décharge », revérifié avant d'agir.
    public ?int $dechargeEmprunteurId = null;

    public string $dechargeMotif = '';

    public function mount(int $courrierId): void
    {
        $courrier = Courrier::with('service')->findOrFail($courrierId);

        // Vérifie les droits côté serveur au lieu de faire confiance à l'identifiant du navigateur.
        $this->authorize('view', $courrier);

        $this->courrierId = $courrierId;

        // Note l'ouverture de la fiche dans le journal des consultations.
        CourrierConsultation::enregistrer($courrierId, 'fiche');

        // Un lien (e-mail, push, cloche) vers un onglet que la personne ne peut pas voir ouvre « Général », jamais un onglet vide.
        $ongletVisible = match ($this->ongletInitial) {
            'historique' => $this->droits['voirHistorique'],
            'pieces-jointes' => $this->droits['voirPiecesJointes'],
            'commentaires' => $this->peutCommenter,
            default => in_array($this->ongletInitial, self::ONGLETS_VALIDES, true),
        };

        if (! $ongletVisible) {
            $this->ongletInitial = 'general';
        }

        $this->preremplirAffectation();

        // Préremplit la cascade de transfert avec la proposition de classement, quand il y en a une.
        if ($courrier->statut === 'en_attente_de_transfert') {
            $this->preselectionnerCascadeDepuisService($courrier->service_propose_id);
        }
    }

    // Recharge le courrier à chaque requête à partir de son identifiant, avec ses relations à l'avance.
    #[Computed]
    public function courrier(): Courrier
    {
        $courrier = Courrier::with([
            'service',
            'servicePropose',
            'regleClassement',
            'motsCles',
            'historiques.auteur',
            'affectationCourante.collaborateur',
            'affectationCourante.affectePar',
            'piecesJointes',
            // Charge à l'avance cette relation, affichée à plusieurs endroits de la page.
            'dossierClassement',
            // Charge la décharge.
            'dechargeActive.emprunteur',
            // Charge le transfert au service.
            'dernierTransfert.service',
            'dernierTransfert.transferePar',
            'dernierTransfert.decidePar',
            'dernierTransfert.originalRemisPar',
            'dernierTransfert.receptionSigneePar',
        ])->findOrFail($this->courrierId);

        $this->authorize('view', $courrier);

        return $courrier;
    }

    // Évalue le droit de modifier une seule fois par affichage plutôt qu'à chaque étiquette de la vue.
    #[Computed]
    public function peutModifier(): bool
    {
        return ! $this->accesRestreint && (Auth::user()?->can('update', $this->courrier) ?? false);
    }

    // Fiche ouverte par le lien d'un e-mail sans être connecté : seules la lecture et les actions du circuit
    // (AccesRestreint::ACTIONS) sont proposées ; le reste de GEC demande de se connecter.
    #[Computed]
    public function accesRestreint(): bool
    {
        return \App\Services\AccesRestreint::actif();
    }

    // Évalue ces droits du circuit une seule fois par affichage.
    #[Computed]
    public function peutAffecter(): bool
    {
        return Auth::user()?->can('affecter', $this->courrier) ?? false;
    }

    // Affiche le bouton « Affecter » seulement quand le courrier est accepté et que la décharge est remise et signée.
    #[Computed]
    public function peutAffecterPremiere(): bool
    {
        return Auth::user()?->can('affecterPremiere', $this->courrier) ?? false;
    }

    #[Computed]
    public function peutTraiter(): bool
    {
        return Auth::user()?->can('traiter', $this->courrier) ?? false;
    }

    // Autorise le raccourci « Traiter moi-même ».
    #[Computed]
    public function peutTraiterMoiMeme(): bool
    {
        return Auth::user()?->can('traiterMoiMeme', $this->courrier) ?? false;
    }

    #[Computed]
    public function peutValider(): bool
    {
        return Auth::user()?->can('valider', $this->courrier) ?? false;
    }

    // Autorise les étapes des circuits Signature DG et Trésorerie.
    #[Computed]
    public function peutEnvoyerSignatureDg(): bool
    {
        return Auth::user()?->can('envoyerSignatureDg', $this->courrier) ?? false;
    }

    #[Computed]
    public function peutSignerDg(): bool
    {
        return Auth::user()?->can('signerDg', $this->courrier) ?? false;
    }

    #[Computed]
    public function peutTraiterTresorerie(): bool
    {
        return Auth::user()?->can('traiterTresorerie', $this->courrier) ?? false;
    }

    // Autorise l'accueil à transférer le courrier au service concerné.
    #[Computed]
    public function peutTransferer(): bool
    {
        return Auth::user()?->can('transferer', $this->courrier) ?? false;
    }

    // Désigne la personne visée par une relance.
    #[Computed]
    public function destinataireRelance(): ?User
    {
        return app(WorkflowService::class)->destinataireRelance($this->courrier);
    }

    // Permet à la personne affectée d'un service de suivi d'orienter le courrier vers le service concerné.
    #[Computed]
    public function peutOrienter(): bool
    {
        return Auth::user()?->can('orienter', $this->courrier) ?? false;
    }

    public function orienter(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('orienter');
        $service = $this->serviceChoisiOuEchec();

        if (! $service) {
            return;
        }

        $reussi = $this->executer(
            fn () => $workflow->orienterVersService($courrier, $service, Auth::user()),
            __('Courrier envoyé au service :nom : vous en faites le suivi.', ['nom' => $service->nom]),
        );

        if ($reussi) {
            Flux::modal('orienter-modal')->close();
        }
    }

    // Permet au responsable du service destinataire d'accepter ou de refuser.
    #[Computed]
    public function peutDeciderTransfert(): bool
    {
        return Auth::user()?->can('accepterTransfert', $this->courrier) ?? false;
    }

    // Permet de transmettre le courrier à une unité placée sous l'entité du courrier.
    #[Computed]
    public function peutTransmettre(): bool
    {
        return Auth::user()?->can('transmettre', $this->courrier) ?? false;
    }

    // Liste les unités actives placées sous l'entité du courrier et qui ont un responsable, pour « Transmettre ».
    #[Computed]
    public function unitesSubordonnees()
    {
        if ($this->courrier->service_id === null) {
            return collect();
        }

        $entite = OrganizationUnit::where('service_id', $this->courrier->service_id)->first();

        if ($entite === null) {
            return collect();
        }

        return OrganizationUnit::query()
            ->where('parent_id', $entite->id)
            ->where('status', OrganizationUnit::STATUT_ACTIF)
            ->whereHas('service', fn ($q) => $q->where('actif', true)->whereNotNull('responsable_id'))
            ->with('service.responsable')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function peutMarquerOriginalRemis(): bool
    {
        return Auth::user()?->can('marquerOriginalRemis', $this->courrier) ?? false;
    }

    // Signature électronique de la réception.
    #[Computed]
    public function peutSignerReception(): bool
    {
        return Auth::user()?->can('signerReceptionOriginal', $this->courrier) ?? false;
    }

    // Masque le contenu tant que le service n'a pas accepté le courrier, aussi côté serveur.
    #[Computed]
    public function peutVoirContenu(): bool
    {
        return Auth::user()?->can('voirContenu', $this->courrier) ?? false;
    }

    // Permet de marquer comme remis un pli confidentiel, réservé à son destinataire.
    #[Computed]
    public function peutCloturerConfidentiel(): bool
    {
        return Auth::user()?->can('cloturerConfidentiel', $this->courrier) ?? false;
    }

    #[Computed]
    public function peutFixerDelai(): bool
    {
        return Auth::user()?->can('fixerDelai', $this->courrier) ?? false;
    }

    // Évalue le droit de classer dans un dossier une seule fois par affichage.
    #[Computed]
    public function peutClasser(): bool
    {
        return ! $this->accesRestreint && (Auth::user()?->can('classer', $this->courrier) ?? false);
    }

    // Évalue les droits fins de la fiche une seule fois par affichage.
    #[Computed]
    public function droits(): array
    {
        $user = Auth::user();
        $courrier = $this->courrier;

        // Accès limité (lien d'e-mail) : la lecture reste permise, les autres actions demandent de se connecter.
        $lecture = ['voirHistorique', 'voirTexteOcr', 'voirPiecesJointes', 'voirConsultations'];

        return collect([
            'reaffecter', 'soumettreValidation', 'validerDirectement', 'renvoyerCorrection', 'rejeter',
            'mettreEnAttente', 'reprendre', 'relancer', 'validerClassement', 'gererMotsCles',
            'voirHistorique', 'voirTexteOcr', 'voirPiecesJointes', 'voirTraitementDocument',
            'repondre', 'creerNote', 'voirConsultations',
        ])->mapWithKeys(fn (string $abilite) => [$abilite => (! $this->accesRestreint || in_array($abilite, $lecture, true))
            && (bool) $user?->can($abilite, $courrier)])->all();
    }

    // Donne les empreintes du document principal et de sa copie PDF/A pour la carte d'archivage.
    #[Computed]
    public function empreintes()
    {
        return EmpreinteFichier::query()
            ->where('fichier_id', $this->courrierId)
            ->whereIn('fichier_type', [EmpreinteFichier::TYPE_COURRIER, EmpreinteFichier::TYPE_COURRIER_PDFA])
            ->get()->keyBy('fichier_type');
    }

    // Donne le journal des consultations de ce courrier.
    #[Computed]
    public function consultations()
    {
        if (! $this->droits['voirConsultations']) {
            return collect();
        }

        return CourrierConsultation::query()->where('courrier_id', $this->courrierId)
            ->with('utilisateur:id,name')
            ->latest('created_at')->latest('id')
            ->limit(50)->get();
    }

    // Liste les dossiers accessibles à l'utilisateur, comme sur la page des dossiers.
    #[Computed]
    public function dossiersAccessibles()
    {
        $user = Auth::user();

        return DossierClassement::query()
            ->when(! $user->hasPrivilege('dossiers_classement.gerer_tout'), fn ($q) => $q->where(fn ($q) => $q
                ->where('cree_par_id', $user->id)
                ->orWhere('responsable_id', $user->id)
                ->orWhereHas('utilisateursAutorises', fn ($q) => $q->where('users.id', $user->id))))
            ->orderBy('nom')
            ->get();
    }

    // Évalue le droit d'émettre une décharge une seule fois par affichage.
    #[Computed]
    public function peutEmettreDecharge(): bool
    {
        return ! $this->accesRestreint && Auth::user()->can('emettreDecharge', $this->courrier);
    }

    // Liste tous les utilisateurs pour le choix de l'emprunteur, car n'importe lequel peut venir chercher un original.
    #[Computed]
    public function utilisateursPourDecharge()
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    // Trie les collaborateurs du service par charge croissante, le moins chargé étant présélectionné.
    #[Computed]
    public function collaborateursDuService()
    {
        // Renvoie une liste vide pour un pli confidentiel sans service, où il n'y a rien à affecter.
        if ($this->courrier->service_id === null) {
            return collect();
        }

        $charge = app(WorkflowService::class)->chargeParCollaborateur($this->courrier->service_id);

        // Inclut les collaborateurs, mais pas le responsable, qui s'affecte le courrier lui-même.
        return User::query()
            ->where('service_id', $this->courrier->service_id)
            ->whereHas('profil', fn ($q) => $q->where('nom', 'Collaborateur'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'charge' => $charge[$u->id] ?? 0])
            ->sortBy('charge')
            ->values();
    }

    // Construit les six étapes du parcours du courrier d'après son statut et son historique réels, avec la date de chaque étape franchie.
    #[Computed]
    public function etapesParcours(): array
    {
        $etapes = [
            'creation' => ['libelle' => __('Création'), 'action' => 'creation'],
            // Franchit l'étape de transfert quand le service accepte, et reconnaît encore l'ancienne validation par la DGA.
            'transfert' => ['libelle' => __('Transfert'), 'action' => ['transfert_accepte', 'service_valide_dga']],
            'affecte' => ['libelle' => __('Affectation'), 'action' => 'affectation'],
            'en_traitement' => ['libelle' => __('Traitement'), 'action' => 'traitement_demarre'],
            'en_validation' => ['libelle' => __('Réponse'), 'action' => 'soumis_validation'],
            'traite' => ['libelle' => __('Clôture'), 'action' => 'validation_acceptee'],
        ];

        // Quand le responsable traite lui-même, affiche « Prise en charge » et pas de « Réponse ».
        $chefTraiteLuiMeme = $this->courrier->affectationCourante !== null
            && $this->courrier->affectationCourante->user_id === $this->courrier->service?->responsable_id;

        if ($chefTraiteLuiMeme) {
            $etapes['affecte']['libelle'] = __('Prise en charge');
            $etapes['affecte']['precision'] = __('par le :titre', ['titre' => mb_strtolower($this->courrier->service->titreChef())]);
            unset($etapes['en_validation']);
        }

        $ordre = array_keys($etapes);

        // Compte comme franchies les étapes déjà atteintes avant une piste annexe, comme l'attente d'information ou le rejet.
        $statutEffectif = match ($this->courrier->statut) {
            'archive' => 'traite',
            'enregistre', 'en_attente_de_transfert', 'en_cours_de_transfert' => 'transfert',
            'en_attente_information', 'rejete' => $this->dernierePositionAvantPause(),
            // Laisse les circuits Signature DG et Trésorerie sur l'étape « Réponse ».
            'en_attente_signature_dg', 'en_attente_tresorerie' => 'en_validation',
            default => $this->courrier->statut,
        };

        // Sans étape « Réponse », ce qui y menait reste sur « Traitement ».
        if ($chefTraiteLuiMeme && $statutEffectif === 'en_validation') {
            $statutEffectif = 'en_traitement';
        }

        $indexActuel = array_search($statutEffectif, $ordre, true);

        $resultat = [];

        foreach ($etapes as $statut => $definition) {
            $indexEtape = array_search($statut, $ordre, true);
            // Marque toujours la création comme franchie, puisque le courrier existe.
            $atteinte = $indexEtape === 0 || ($indexActuel !== false && $indexEtape <= $indexActuel);
            // Traite l'étape de transfert à part, courante seulement pendant le transfert lui-même ou un rejet à cette étape.
            $courante = $statut === 'transfert'
                ? in_array($this->courrier->statut, ['en_attente_de_transfert', 'en_cours_de_transfert'], true)
                    || ($this->courrier->statut === 'rejete' && $statutEffectif === 'transfert')
                : $statut === $statutEffectif;

            // Clôture un pli confidentiel par sa remise, pas par une validation.
            $dateAtteinte = $atteinte
                ? ($this->courrier->historiques->first(fn ($entree) => in_array($entree->action, (array) $definition['action'], true))
                    ?? ($statut === 'traite' ? $this->courrier->historiques->firstWhere('action', 'confidentiel_remis') : null))?->created_at
                : null;

            $resultat[] = [
                'statut' => $statut,
                'libelle' => $definition['libelle'],
                // Ligne facultative sous la date.
                'precision' => $definition['precision'] ?? null,
                'atteinte' => $atteinte,
                'courante' => $courante,
                // Affiche sous chaque étape sa date réelle, ou « Non applicable » quand elle n'a jamais été nécessaire.
                'sousLibelle' => match (true) {
                    $dateAtteinte !== null => $dateAtteinte->format('d/m H:i'),
                    $courante => __('En cours'),
                    $statut === 'transfert' && $atteinte => __('Non applicable'),
                    $statut === 'en_validation' && ! $atteinte => __('En attente'),
                    $statut === 'traite' && ! $atteinte => __('Non clôturé'),
                    default => __('En attente'),
                },
            ];
        }

        return $resultat;
    }

    // Retrouve la dernière étape réellement franchie avant une mise en attente ou un rejet, d'après l'historique.
    private function dernierePositionAvantPause(): string
    {
        $actionVersEtape = [
            'creation' => 'creation',
            'transfert' => 'transfert',
            'service_valide_dga' => 'transfert',
            'transfert_accepte' => 'transfert',
            'affectation' => 'affecte',
            'reaffectation' => 'affecte',
            'traitement_demarre' => 'en_traitement',
            'validation_refusee' => 'en_traitement',
            'reprise' => 'en_traitement',
            'soumis_validation' => 'en_validation',
            'validation_acceptee' => 'traite',
        ];

        foreach ($this->courrier->historiques as $entree) {
            if (isset($actionVersEtape[$entree->action])) {
                return $actionVersEtape[$entree->action];
            }
        }

        return 'creation';
    }

    // Met à jour la fiche ouverte dans un autre onglet quand le statut change, et invalide les données qui en dépendent.
    #[On('echo-private:courrier.{courrierId},.statut.change')]
    public function statutChange(): void
    {
        unset(
            $this->courrier,
            $this->etapesParcours,
            $this->peutModifier,
            $this->peutAffecter,
            $this->peutAffecterPremiere,
            $this->peutTraiterMoiMeme,
            $this->peutTraiter,
            $this->peutValider,
            $this->peutEnvoyerSignatureDg,
            $this->peutSignerDg,
            $this->peutTraiterTresorerie,
            $this->peutTransferer,
            $this->peutOrienter,
            $this->peutDeciderTransfert,
            $this->peutMarquerOriginalRemis,
            $this->peutSignerReception,
            $this->peutVoirContenu,
            $this->peutTransmettre,
            $this->unitesSubordonnees,
            $this->peutCloturerConfidentiel,
            $this->peutFixerDelai,
            $this->collaborateursDuService,
        );

        $this->preremplirAffectation();

        Flux::toast(variant: 'warning', text: __('Ce courrier a été mis à jour par un autre utilisateur - la fiche vient d\'être actualisée.'));
    }

    // Rafraîchit la fiche quand l'OCR est terminé, sans interroger le serveur en boucle.
    #[On('echo-private:courrier.{courrierId},.ocr.termine')]
    public function ocrTermine(array $evenement = []): void
    {
        unset($this->courrier);

        $statut = $evenement['statut'] ?? null;

        Flux::toast(
            variant: $statut === 'reussi' ? 'success' : 'warning',
            text: match ($statut) {
                'reussi' => __('Numérisation terminée : texte extrait (confiance :c %).', ['c' => $evenement['confiance'] ?? '-']),
                'echec_qualite' => __('Numérisation terminée : scan jugé illisible, un nouveau scan est recommandé.'),
                default => __('Numérisation terminée : le traitement OCR a échoué (voir l\'historique).'),
            },
        );
    }

    // Rafraîchit la fiche quand la proposition de classement change.
    #[On('echo-private:courrier.{courrierId},.classement.propose')]
    public function classementPropose(): void
    {
        unset($this->courrier);

        Flux::toast(
            variant: 'success',
            text: $this->courrier->classement_statut === 'propose'
                ? __('Le système propose un classement - à valider ou ignorer.')
                : __('Analyse automatique terminée.'),
        );
    }

    // Permet à l'agent de valider la proposition de classement, de l'ignorer ou de corriger par « Modifier ».
    public function validerClassement(): void
    {
        $courrier = $this->courrierModifiable('validerClassement');

        if ($courrier->classement_statut !== 'propose') {
            return;
        }

        DB::transaction(function () use ($courrier) {
            $changements = [];

            if ($courrier->type_document_propose && $courrier->type_document_propose !== $courrier->type_document) {
                $changements[] = "type « {$courrier->type_document} » → « {$courrier->type_document_propose} »";
                $courrier->type_document = $courrier->type_document_propose;
            }

            if ($courrier->service_propose_id && $courrier->service_propose_id !== $courrier->service_id) {
                $changements[] = 'service modifié';
                $courrier->service_id = $courrier->service_propose_id;
            }

            $courrier->classement_statut = 'valide';
            $courrier->save();

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => Auth::id(),
                'action' => 'classement_valide',
                'commentaire' => $changements ? implode(', ', $changements) : 'Proposition identique aux valeurs saisies.',
            ]);
        });

        unset($this->courrier);

        Flux::toast(variant: 'success', text: __('Classement validé.'));
    }

    public function ignorerClassement(): void
    {
        $courrier = $this->courrierModifiable('validerClassement');

        if ($courrier->classement_statut !== 'propose') {
            return;
        }

        $courrier->update(['classement_statut' => 'ignore']);

        CourrierHistorique::create([
            'courrier_id' => $courrier->id,
            'auteur_id' => Auth::id(),
            'action' => 'classement_ignore',
            'commentaire' => 'Valeurs saisies conservées.',
        ]);

        unset($this->courrier);

        Flux::toast(variant: 'success', text: __('Proposition ignorée, valeurs saisies conservées.'));
    }

    public function ajouterMotCle(): void
    {
        $courrier = $this->courrierModifiable('gererMotsCles');

        $this->validate(['nouveauMotCle' => ['required', 'string', 'min:2', 'max:60']]);

        $libelle = ClassificationService::libelle($this->nouveauMotCle);
        $motCle = MotCle::firstOrCreate(['libelle' => $libelle]);

        if (! $courrier->motsCles()->where('mot_cle_id', $motCle->id)->exists()) {
            $courrier->motsCles()->attach($motCle->id, ['source' => 'manuel']);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => Auth::id(),
                'action' => 'mot_cle_ajoute',
                'commentaire' => $libelle,
            ]);
        }

        $this->reset('nouveauMotCle');
        unset($this->courrier);
    }

    public function retirerMotCle(int $motCleId): void
    {
        $courrier = $this->courrierModifiable('gererMotsCles');
        $motCle = $courrier->motsCles()->where('mot_cle_id', $motCleId)->first();

        if (! $motCle) {
            return;
        }

        $courrier->motsCles()->detach($motCleId);

        CourrierHistorique::create([
            'courrier_id' => $courrier->id,
            'auteur_id' => Auth::id(),
            'action' => 'mot_cle_retire',
            'commentaire' => $motCle->libelle,
        ]);

        unset($this->courrier);
    }

    // S'affecte le courrier et démarre le traitement en une action, après avoir revérifié le droit côté serveur.
    public function traiterMoiMeme(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('traiterMoiMeme');

        $avecDelai = $this->delaiValeur !== null && Auth::user()->can('fixerDelai', $courrier);

        if ($avecDelai) {
            $this->validerDelai();
        }

        $this->executer(function () use ($workflow, $courrier, $avecDelai) {
            $workflow->affecter($courrier, Auth::user(), Auth::user());

            if ($avecDelai) {
                $workflow->fixerDelai($courrier->fresh(), $this->minutesDelai(), Auth::user());
            }

            $workflow->demarrerTraitement($courrier->fresh(), Auth::user());
        }, __('Courrier affecté et traitement démarré.'));
    }

    // Affecte le courrier à un collaborateur du service, vérifié côté serveur, une fois la décharge remise et signée.
    public function affecter(WorkflowService $workflow): void
    {
        if ($this->modeAffectation === 'moi') {
            $this->traiterMoiMeme($workflow);

            return;
        }

        $courrier = $this->courrierPour('affecterPremiere');
        $collaborateur = $this->collaborateurDuServiceOuEchec($courrier);

        if (! $collaborateur) {
            return;
        }

        // Fixe le délai du chronomètre en même temps que l'affectation quand le responsable en a le droit.
        $avecDelai = $this->delaiValeur !== null && Auth::user()->can('fixerDelai', $courrier);

        if ($avecDelai) {
            $this->validerDelai();
        }

        $this->executer(function () use ($workflow, $courrier, $collaborateur, $avecDelai) {
            $workflow->affecter($courrier, $collaborateur, Auth::user());

            if ($avecDelai) {
                $workflow->fixerDelai($courrier->fresh(), $this->minutesDelai(), Auth::user());
            }
        }, __('Courrier affecté à :nom.', ['nom' => $collaborateur->name]));
    }

    // Fixe un nouveau délai à partir de maintenant, avec un motif obligatoire.
    public function modifierDelai(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('fixerDelai');

        $this->validerDelai();
        $this->validate(['motifDelai' => ['required', 'string', 'min:5', 'max:500']], [], ['motifDelai' => __('motif du changement de délai')]);

        $this->executer(fn () => $workflow->fixerDelai($courrier, $this->minutesDelai(), Auth::user(), $this->motifDelai), __('Délai de traitement mis à jour.'));
    }

    private function validerDelai(): void
    {
        $this->validate([
            'delaiUnite' => ['required', 'in:heures,jours'],
            'delaiValeur' => ['required', 'integer', 'min:1', 'max:'.($this->delaiUnite === 'heures' ? 2000 : 365)],
        ], [], ['delaiValeur' => __('délai'), 'delaiUnite' => __('unité')]);
    }

    private function minutesDelai(): int
    {
        return $this->delaiValeur * ($this->delaiUnite === 'heures' ? 60 : 24 * 60);
    }

    // Transfère directement au service choisi, après avoir revérifié qu'il est actif et a un responsable.
    public function transferer(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('transferer');
        $service = $this->serviceChoisiOuEchec();

        if (! $service) {
            return;
        }

        $reussi = $this->executer(
            fn () => $workflow->transfererAuService($courrier, $service, Auth::user()),
            __('Courrier transféré au service :nom - en attente de son acceptation.', ['nom' => $service->nom]),
        );

        if ($reussi) {
            Flux::modal('transferer-modal')->close();
        }
    }

    // Accepte le transfert : numéro de décharge, contenu visible et agent prévenu qu'il peut remettre l'original.
    public function accepterTransfert(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('accepterTransfert');

        $reussi = $this->executer(
            fn () => $workflow->accepterTransfert($courrier, Auth::user()),
            __('Courrier accepté - l\'accueil est prévenu qu\'il peut vous remettre l\'original.'),
        );

        if ($reussi) {
            Flux::modal('accepter-transfert-modal')->close();
        }
    }

    // Refuse avec un motif : le courrier retourne à l'accueil et le responsable est redirigé.
    public function refuserTransfert(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('refuserTransfert');

        $this->validate(['motifRefusTransfert' => ['required', 'string', 'min:5', 'max:500']], [], ['motifRefusTransfert' => __('motif')]);

        $reussi = $this->executer(
            fn () => $workflow->refuserTransfert($courrier, Auth::user(), $this->motifRefusTransfert),
            __('Courrier refusé - renvoyé à l\'accueil pour être réorienté.'),
        );

        if ($reussi) {
            Flux::modal('refuser-transfert-modal')->close();

            if (Auth::user()->cannot('view', $courrier->fresh())) {
                $this->redirect(route('dashboard'), navigate: true);
            }
        }
    }

    // Transmet le courrier accepté à une unité rattachée, dont le chef le reçoit à affecter.
    public function transmettre(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('transmettre');
        $unite = $this->unitesSubordonnees->firstWhere('id', $this->uniteTransmissionId);

        if ($unite === null) {
            $this->addError('uniteTransmissionId', __('Choisissez une unité rattachée à la vôtre.'));

            return;
        }

        $this->executer(
            fn () => $workflow->transmettreAUnite($courrier, $unite->service, Auth::user()),
            __('Courrier transmis à :unite (:chef).', ['unite' => $unite->name, 'chef' => $unite->service->responsable?->name]),
        );
    }

    // Note que l'accueil a remis l'original papier au service.
    public function marquerOriginalRemis(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('marquerOriginalRemis');

        $reussi = $this->executer(
            fn () => $workflow->marquerOriginalRemis($courrier, Auth::user()),
            __('Original papier marqué comme remis au service.'),
        );

        if ($reussi) {
            Flux::modal('remise-original-modal')->close();
        }
    }

    // Signe la réception de l'original dans l'application.
    public function signerReceptionOriginal(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('signerReceptionOriginal');

        $this->executer(
            fn () => $workflow->signerReceptionOriginal($courrier, Auth::user()),
            __('Réception de l\'original signée - votre nom figure sur la décharge.'),
        );
    }

    // Ouvre la fenêtre de classement, préremplie avec le dossier actuel s'il y en a un.
    public function ouvrirClassement(): void
    {
        $this->authorize('classer', $this->courrier);

        $this->dossierAClasserId = $this->courrier->dossier_classement_id;

        Flux::modal('classement-dossier-modal')->show();
    }

    public function classerDansDossier(DossierClassementService $service): void
    {
        $courrier = Courrier::findOrFail($this->courrierId);
        $this->authorize('classer', $courrier);

        $dossier = $this->dossiersAccessibles->firstWhere('id', $this->dossierAClasserId);

        if (! $dossier || Auth::user()->cannot('view', $dossier)) {
            $this->addError('dossierAClasserId', __('Choisissez un dossier.'));

            return;
        }

        $service->classer($courrier, $dossier, Auth::user());

        $this->reset('dossierAClasserId');
        unset($this->courrier, $this->dossiersAccessibles);

        Flux::modal('classement-dossier-modal')->close();
        Flux::toast(variant: 'success', text: __('Courrier classé dans « :nom ».', ['nom' => $dossier->nom]));
    }

    public function retirerDuDossier(DossierClassementService $service): void
    {
        $courrier = Courrier::findOrFail($this->courrierId);
        $this->authorize('classer', $courrier);

        if ($courrier->dossier_classement_id !== null && Auth::user()->cannot('view', $courrier->dossierClassement)) {
            return;
        }

        $service->retirer($courrier, Auth::user());

        $this->reset('dossierAClasserId');
        unset($this->courrier, $this->dossiersAccessibles);

        Flux::modal('classement-dossier-modal')->close();
        Flux::toast(variant: 'success', text: __('Courrier retiré du dossier.'));
    }

    // Décharge.
    public function ouvrirDecharge(): void
    {
        $this->authorize('emettreDecharge', $this->courrier);

        $this->reset('dechargeEmprunteurId', 'dechargeMotif');

        Flux::modal('decharge-modal')->show();
    }

    public function emettreDecharge(WorkflowService $workflow): void
    {
        $courrier = Courrier::findOrFail($this->courrierId);
        $this->authorize('emettreDecharge', $courrier);

        $data = $this->validate([
            'dechargeEmprunteurId' => ['required', 'integer'],
            'dechargeMotif' => ['nullable', 'string', 'max:500'],
        ], [], ['dechargeEmprunteurId' => __('emprunteur'), 'dechargeMotif' => __('motif')]);

        // Vérifie que l'emprunteur est un vrai utilisateur existant.
        $emprunteur = $this->utilisateursPourDecharge->firstWhere('id', $data['dechargeEmprunteurId']);

        if (! $emprunteur) {
            $this->addError('dechargeEmprunteurId', __('Choisissez un emprunteur.'));

            return;
        }

        try {
            $decharge = $workflow->emettreDecharge($courrier, $emprunteur, Auth::user(), $data['dechargeMotif'] ?: null);
        } catch (RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $this->reset('dechargeEmprunteurId', 'dechargeMotif');
        unset($this->courrier);

        Flux::modal('decharge-modal')->close();
        Flux::toast(variant: 'success', text: __('Décharge :ref émise.', ['ref' => $decharge->numero_reference]));
    }

    public function marquerDechargeRendue(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('emettreDecharge');

        $decharge = $courrier->dechargeActive;

        if (! $decharge) {
            return;
        }

        $workflow->marquerDechargeRendue($decharge, Auth::user());

        unset($this->courrier);

        Flux::toast(variant: 'success', text: __('Original marqué comme rendu.'));
    }

    public function reaffecter(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('reaffecter');
        $collaborateur = $this->collaborateurDuServiceOuEchec($courrier);

        if (! $collaborateur) {
            return;
        }

        $this->validate(['motifReaffectation' => ['required', 'string', 'min:5', 'max:500']], [], ['motifReaffectation' => __('motif de la réaffectation')]);

        $this->executer(fn () => $workflow->reaffecter($courrier, $collaborateur, Auth::user(), $this->motifReaffectation), __('Courrier réaffecté à :nom.', ['nom' => $collaborateur->name]));
    }

    public function demarrerTraitement(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('traiter');

        $this->executer(fn () => $workflow->demarrerTraitement($courrier, Auth::user()), __('Traitement démarré.'));
    }

    public function soumettrePourValidation(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('soumettreValidation');

        $this->executer(fn () => $workflow->soumettrePourValidation($courrier, Auth::user(), $this->commentaireCirculation ?: null), __('Soumis pour validation.'));
    }

    // Soumet et valide en une seule action quand la même personne traite et valide.
    public function validerDirectement(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('validerDirectement');
        $commentaire = $this->commentaireCirculation ?: null;

        $this->executer(function () use ($workflow, $courrier, $commentaire) {
            $workflow->soumettrePourValidation($courrier, Auth::user(), $commentaire);
            $workflow->valider($courrier->fresh(), Auth::user(), $commentaire);
        }, __('Courrier validé - traité.'));
    }

    public function valider(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('valider');

        $this->executer(fn () => $workflow->valider($courrier, Auth::user(), $this->commentaireCirculation ?: null), __('Courrier validé - traité.'));
    }

    public function renvoyerPourCorrection(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('renvoyerCorrection');

        $this->validate(['motifRenvoi' => ['required', 'string', 'min:5', 'max:500']], [], ['motifRenvoi' => __('motif du renvoi')]);

        $this->executer(fn () => $workflow->renvoyerPourCorrection($courrier, Auth::user(), $this->motifRenvoi), __('Renvoyé pour correction.'), 'warning');
    }

    // Circuits Signature DG et Trésorerie.
    public function envoyerSignatureDg(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('envoyerSignatureDg');

        $this->executer(fn () => $workflow->envoyerPourSignatureDg($courrier, Auth::user(), $this->commentaireCirculation ?: null), __('Courrier envoyé en signature DG.'));
    }

    public function signerEtCloturer(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('signerDg');

        $this->executer(fn () => $workflow->signerEtCloturer($courrier, Auth::user(), $this->commentaireCirculation ?: null), __('Courrier signé et clôturé.'));
    }

    public function signerEtEnvoyerTresorerie(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('signerDg');

        $this->executer(fn () => $workflow->signerEtEnvoyerTresorerie($courrier, Auth::user(), $this->commentaireCirculation ?: null), __('Courrier signé et transmis à la trésorerie.'));
    }

    public function traiterParTresorerie(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('traiterTresorerie');

        $this->executer(fn () => $workflow->traiterParTresorerie($courrier, Auth::user(), $this->commentaireCirculation ?: null), __('Courrier traité par la trésorerie.'));
    }

    public function mettreEnAttente(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('mettreEnAttente');

        $this->validate(['motifAttente' => ['required', 'string', 'min:5', 'max:500']], [], ['motifAttente' => __('motif de la mise en attente')]);

        $this->executer(fn () => $workflow->mettreEnAttente($courrier, Auth::user(), $this->motifAttente), __('Courrier mis en attente d\'information.'), 'warning');
    }

    // Relance manuellement la personne affectée.
    public function relancer(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('relancer');

        $this->validate(['messageRelance' => ['nullable', 'string', 'max:500']], [], ['messageRelance' => __('message de la relance')]);

        // Limite les relances à une toutes les 10 minutes par courrier.
        $cle = 'relance-courrier:'.$courrier->id;

        if (RateLimiter::tooManyAttempts($cle, 1)) {
            $this->addError('messageRelance', __('Une relance vient d\'être envoyée pour ce courrier : réessayez dans :n minute(s).', ['n' => max(1, (int) ceil(RateLimiter::availableIn($cle) / 60))]));

            return;
        }

        $nom = $workflow->destinataireRelance($courrier)?->name;

        if ($this->executer(fn () => $workflow->relancer($courrier, Auth::user(), trim($this->messageRelance) ?: null), __('Relance envoyée à :nom.', ['nom' => $nom]))) {
            RateLimiter::hit($cle, 600);
        }
    }

    public function reprendre(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('reprendre');

        $this->executer(fn () => $workflow->reprendre($courrier, Auth::user()), __('Traitement repris.'));
    }

    public function cloturerConfidentiel(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('cloturerConfidentiel');

        $this->executer(fn () => $workflow->cloturerConfidentiel($courrier, Auth::user()), __('Pli confidentiel marqué comme remis - il sera archivé automatiquement.'));
    }

    public function rejeter(WorkflowService $workflow): void
    {
        $courrier = $this->courrierPour('rejeter');

        $this->validate(['motifRejet' => ['required', 'string', 'min:5', 'max:500']], [], ['motifRejet' => __('motif du rejet')]);

        $this->executer(fn () => $workflow->rejeter($courrier, Auth::user(), $this->motifRejet), __('Courrier rejeté.'), 'danger');
    }

    // Laisse la mise en attente et la reprise au collaborateur affecté comme au responsable.

    // Passe toute transition par ici, en revérifiant que le statut actuel l'autorise encore.
    private function executer(\Closure $action, string $messageSucces, string $variantSucces = 'success'): bool
    {
        try {
            $action();
        } catch (RuntimeException $e) {
            report($e);
            unset($this->courrier);
            // Referme la fenêtre de l'action pour montrer la fiche à jour.
            Flux::modals()->close();
            Flux::toast(variant: 'danger', text: __('Action impossible : la fiche a changé entre-temps, elle vient d\'être actualisée.'));

            return false;
        }

        $this->reinitialiserCirculation();

        Flux::modals()->close();
        Flux::toast(variant: $variantSucces, text: $messageSucces);

        return true;
    }

    private function collaborateurDuServiceOuEchec(Courrier $courrier): ?User
    {
        // Garde cette liste cohérente avec celle affichée, sans le responsable de service.
        $collaborateur = User::query()
            ->where('id', $this->collaborateurSelectionne)
            ->where('service_id', $courrier->service_id)
            ->whereHas('profil', fn ($q) => $q->where('nom', 'Collaborateur'))
            ->first();

        if (! $collaborateur) {
            $this->addError('collaborateurSelectionne', __('Choisissez un collaborateur du service.'));
        }

        return $collaborateur;
    }

    private function reinitialiserCirculation(): void
    {
        $this->reset('collaborateurSelectionne', 'modeAffectation', 'motifRefusTransfert', 'uniteTransmissionId', 'motifReaffectation', 'motifRenvoi', 'motifAttente', 'motifRejet', 'messageRelance', 'commentaireCirculation', 'delaiValeur', 'delaiUnite', 'motifDelai');
        $this->reinitialiserCascade();
        unset(
            $this->courrier,
            $this->etapesParcours,
            $this->peutModifier,
            $this->peutAffecter,
            $this->peutAffecterPremiere,
            $this->peutTraiterMoiMeme,
            $this->peutTraiter,
            $this->peutValider,
            $this->peutEnvoyerSignatureDg,
            $this->peutSignerDg,
            $this->peutTraiterTresorerie,
            $this->peutTransferer,
            $this->peutDeciderTransfert,
            $this->peutMarquerOriginalRemis,
            $this->peutSignerReception,
            $this->peutVoirContenu,
            $this->peutTransmettre,
            $this->unitesSubordonnees,
            $this->peutCloturerConfidentiel,
            $this->peutFixerDelai,
            $this->collaborateursDuService,
        );

        $this->preremplirAffectation();
    }

    // Présélectionne le collaborateur le moins chargé et propose le délai actuel du courrier, sans écraser un choix déjà fait.
    private function preremplirAffectation(): void
    {
        if ($this->courrier->statut !== 'enregistre') {
            return;
        }

        if ($this->collaborateurSelectionne === null && ($premier = $this->collaborateursDuService->first())) {
            $this->collaborateurSelectionne = $premier['id'];
        }

        if ($this->delaiValeur === null) {
            $this->delaiValeur = SlaCalculatorService::delaiJours($this->courrier->sla_jours, $this->courrier->type_document);
        }
    }

    // Revérifie les droits à chaque action, en plus du droit de modifier ce courrier.
    private function courrierModifiable(string $abilite = 'update'): Courrier
    {
        $courrier = Courrier::findOrFail($this->courrierId);

        $this->authorize($abilite, $courrier);

        return $courrier;
    }

    // Charge le courrier avec ce qu'il faut pour vérifier le droit demandé.
    private function courrierPour(string $abilite): Courrier
    {
        $courrier = Courrier::with(['service', 'affectationCourante'])->findOrFail($this->courrierId);

        $this->authorize($abilite, $courrier);

        return $courrier;
    }

    // ===== Commentaires =====

    public string $nouveauCommentaire = '';

    // Réserve les commentaires aux participants du courrier : administrateur, responsable du service, personne affectée, auteurs d'actions et commentateurs.
    #[Computed]
    public function peutCommenter(): bool
    {
        $user = Auth::user();
        $courrier = $this->courrier;

        if ($user === null || ! $this->peutVoirContenu) {
            return false;
        }

        return $user->profil?->nom === 'Administrateur'
            || $user->id === $courrier->service?->responsable_id
            || $user->id === $courrier->affectationCourante?->user_id
            || CourrierHistorique::where('courrier_id', $courrier->id)->where('auteur_id', $user->id)->exists()
            || CourrierCommentaire::where('courrier_id', $courrier->id)->where('user_id', $user->id)->exists();
    }

    #[Computed]
    public function commentaires()
    {
        if (! $this->peutCommenter) {
            return collect();
        }

        return CourrierCommentaire::with('auteur:id,name')
            ->where('courrier_id', $this->courrierId)->oldest()->oldest('id')->limit(200)->get();
    }

    public function commenter(): void
    {
        $courrier = Courrier::findOrFail($this->courrierId);
        $this->authorize('view', $courrier);
        $this->authorize('voirContenu', $courrier);
        abort_unless($this->peutCommenter, 403);

        // Limite les commentaires à 10 par minute et par personne.
        $cle = 'commentaire:'.Auth::id();

        if (RateLimiter::tooManyAttempts($cle, 10)) {
            $this->addError('nouveauCommentaire', __('Trop de commentaires en peu de temps : réessayez dans une minute.'));

            return;
        }

        RateLimiter::hit($cle, 60);

        $this->validate(
            ['nouveauCommentaire' => ['required', 'string', 'max:'.CourrierCommentaire::LONGUEUR_MAX]],
            [],
            ['nouveauCommentaire' => __('commentaire')],
        );

        $auteur = Auth::user();
        $texte = trim($this->nouveauCommentaire);

        CourrierCommentaire::create(['courrier_id' => $courrier->id, 'user_id' => $auteur->id, 'contenu' => $texte]);

        // Prévient la personne affectée et ceux qui ont déjà commenté.
        $destinataires = User::whereIn('id', CourrierCommentaire::where('courrier_id', $courrier->id)->pluck('user_id')
            ->push($courrier->affectationCourante?->user_id)->filter()->unique())
            ->where('id', '!=', $auteur->id)->get()
            ->filter(fn (User $u) => $u->can('view', $courrier) && $u->can('voirContenu', $courrier));

        if ($destinataires->isNotEmpty()) {
            try {
                Notification::send($destinataires, new CourrierNotification($courrier, 'commentaire', Str::limit($texte, 200), $auteur));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->reset('nouveauCommentaire');
        unset($this->commentaires);
    }

    // Préremplit la cascade quand la proposition de classement arrive après l'ouverture de la fiche (OCR terminé ensuite).
    public function rendering(): void
    {
        if ($this->siteSelectionneId !== ($this->siteAutomatique?->id)
            || $this->directionSelectionneeId || $this->departementSelectionneId || $this->uniteSelectionneeId) {
            return;
        }

        $courrier = $this->courrier;

        if ($courrier->statut === 'en_attente_de_transfert' && $courrier->service_propose_id) {
            $this->preselectionnerCascadeDepuisService($courrier->service_propose_id);
            unset($this->directionsDisponibles, $this->departementsDisponibles, $this->unitesDisponibles, $this->destinataireCascade, $this->nomParentCascade);
        }
    }

    public function render()
    {
        return view('frontend::showCourrier');
    }
}
