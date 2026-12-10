<?php

namespace App\Livewire\Backend;

use App\Livewire\Backend\Forms\CourrierForm;
use App\Models\ListeReference;
use App\Models\NumeroSequence;
use App\Models\Parametre;
use App\Models\TransfertService;
use App\Services\NotificationPreferenceService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

// Page de réglage du système (numéros, délais, listes de référence) qui remplace l'ancien fichier de configuration.
#[Title('Paramètres système')]
class ParametreSysteme extends Component
{
    public string $numeroReferencePrefixe = '';

    // Texte et non entier, car Livewire retire un entier vidé du formulaire.
    public string $numeroReferenceChiffresSequence = '6';

    // Prochain numéro d'ordre de l'année en cours (texte, comme les autres champs numériques) et sa valeur à l'ouverture de la page :
    // le compteur n'est modifié que si l'administrateur a changé ce champ, jamais par un simple enregistrement d'un autre réglage.
    public string $numeroReferenceProchain = '1';

    public int $numeroReferenceProchainInitial = 1;

    public string $slaJoursDefaut = '10';

    public string $slaSeuilRisqueJours = '2';

    public string $slaRelanceJours = '2';

    // Laisser vide désactive l'escalade.
    public string $slaEscaladeJours = '';

    // Un champ par type de document, vide quand le délai par défaut s'applique.
    public array $slaParType = [];

    public array $notificationsDefaut = [];

    // ===== Groupe A — anciennes constantes codées en dur =====
    // Réglages numériques gardés sous forme de texte, puis validés comme entiers.
    public string $niveauConfidentialiteMax = '5';

    public string $scanResolutionMinimale = '600';

    public string $ocrConfianceMinimale = '55';

    public string $ocrLongueurMinimaleTexte = '20';

    public string $dashboardDelaiMoyenPeriodeJours = '90';

    // Durée de validité d'un mot de passe en jours, 0 pour ne jamais l'expirer.
    public string $motDePasseExpirationJours = '90';

    // ===== Modèle de décharge =====
    public array $modeleDecharge = [];

    // Format du numéro de décharge, sans effet sur ceux déjà émis.
    public string $dechargeNumeroPrefixe = 'ACC';

    // Texte pour la même raison que plus haut.
    public string $dechargeNumeroChiffres = '6';

    // ===== Groupe B — ajout d'une valeur à une liste =====
    public string $nouveauTypeDocument = '';

    public string $nouveauModeReception = '';

    public string $nouvellePriorite = '';

    // ===== Groupe B — renommage en ligne =====
    public ?int $renommageListeId = null;

    public string $renommageListeValeur = '';

    public function mount(): void
    {
        $this->verifierAcces();

        $parametres = Parametre::actuel();

        $this->numeroReferencePrefixe = $parametres->numero_reference_prefixe;
        $this->numeroReferenceChiffresSequence = (string) $parametres->numero_reference_chiffres_sequence;
        $this->numeroReferenceProchainInitial = $this->prochainNumeroReel();
        $this->numeroReferenceProchain = (string) $this->numeroReferenceProchainInitial;
        $this->slaJoursDefaut = (string) $parametres->sla_jours_defaut;
        $this->slaSeuilRisqueJours = (string) $parametres->sla_seuil_risque_jours;
        $this->slaRelanceJours = (string) $parametres->sla_relance_jours;
        $this->slaEscaladeJours = $parametres->sla_escalade_jours !== null ? (string) $parametres->sla_escalade_jours : '';
        $this->niveauConfidentialiteMax = (string) $parametres->niveau_confidentialite_max;
        $this->scanResolutionMinimale = (string) $parametres->scan_resolution_minimale;
        $this->ocrConfianceMinimale = (string) $parametres->ocr_confiance_minimale;
        $this->ocrLongueurMinimaleTexte = (string) $parametres->ocr_longueur_minimale_texte;
        $this->dashboardDelaiMoyenPeriodeJours = (string) $parametres->dashboard_delai_moyen_periode_jours;
        $this->motDePasseExpirationJours = (string) ($parametres->mot_de_passe_expiration_jours ?? 90);
        $this->modeleDecharge = $parametres->modeleDecharge();
        $this->dechargeNumeroPrefixe = $parametres->decharge_numero_prefixe ?? 'ACC';
        $this->dechargeNumeroChiffres = (string) ($parametres->decharge_numero_chiffres ?? 6);
        $this->notificationsDefaut = app(NotificationPreferenceService::class)->preferencesParDefaut();
        $this->chargerModelesDocuments();

        $parType = $parametres->sla_par_type ?? [];
        foreach (CourrierForm::typesDocument() as $type) {
            $this->slaParType[$type] = isset($parType[$type]) ? (string) $parType[$type] : '';
        }
    }

    // Revérifie le privilège à chaque action, car le montage n'est pas rejoué entre deux actions.
    private function verifierAcces(): void
    {
        abort_unless(Auth::user()->hasPrivilege('administration.sla'), 403);
    }

    // Prochain numéro d'ordre réellement disponible cette année.
    private function prochainNumeroReel(): int
    {
        return ((int) NumeroSequence::where('annee', (int) now()->year)->value('dernier_numero')) + 1;
    }

    // Montre le prochain numéro de référence sans toucher à la séquence réelle.
    #[Computed]
    public function apercuProchainNumero(): string
    {
        $annee = (int) now()->year;
        $saisi = (int) $this->numeroReferenceProchain;
        $prochain = $saisi >= 1 ? $saisi : $this->prochainNumeroReel();

        $prefixe = trim($this->numeroReferencePrefixe) ?: 'GEC';
        // Utilise 6 chiffres tant que la saisie est vide ou incomplète.
        $chiffres = max(1, min(10, (int) $this->numeroReferenceChiffresSequence ?: 6));

        return sprintf('%s-%d-%0'.$chiffres.'d', $prefixe, $annee, $prochain);
    }

    // Montre le prochain numéro de décharge au format saisi.
    #[Computed]
    public function apercuNumeroDecharge(): string
    {
        $parametres = new Parametre([
            'decharge_numero_prefixe' => strtoupper(trim($this->dechargeNumeroPrefixe)) ?: 'ACC',
            'decharge_numero_chiffres' => (int) $this->dechargeNumeroChiffres ?: 6,
        ]);

        return $parametres->formaterNumeroDecharge((int) TransfertService::max('id') + 1);
    }

    #[Computed]
    public function listesTypeDocument()
    {
        return ListeReference::toutes(ListeReference::TYPE_DOCUMENT);
    }

    #[Computed]
    public function listesModeReception()
    {
        return ListeReference::toutes(ListeReference::MODE_RECEPTION);
    }

    #[Computed]
    public function listesPriorite()
    {
        return ListeReference::toutes(ListeReference::PRIORITE);
    }

    public function enregistrer(): void
    {
        $this->verifierAcces();

        $reglesDecharge = collect(Parametre::reglesModeleDecharge())->mapWithKeys(fn ($regle, $champ) => ["modeleDecharge.{$champ}" => $regle])->all();
        $categoriesNotification = array_keys(NotificationPreferenceService::CATEGORIES);
        $reglesNotifications = [
            'notificationsDefaut' => ['required', 'array:'.implode(',', $categoriesNotification)],
        ];

        foreach ($categoriesNotification as $categorie) {
            $reglesNotifications["notificationsDefaut.{$categorie}"] = ['required', 'array:email,application'];
            foreach (NotificationPreferenceService::CANAUX as $canal) {
                $reglesNotifications["notificationsDefaut.{$categorie}.{$canal}"] = ['required', 'boolean'];
            }
        }

        $data = $this->validate($reglesDecharge + $reglesNotifications + [
            'numeroReferencePrefixe' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'numeroReferenceChiffresSequence' => ['required', 'integer', 'min:3', 'max:10'],
            'numeroReferenceProchain' => ['required', 'integer', 'min:1', 'max:999999999'],
            'dechargeNumeroPrefixe' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'dechargeNumeroChiffres' => ['required', 'integer', 'min:3', 'max:10'],
            'slaJoursDefaut' => ['required', 'integer', 'min:1', 'max:365'],
            'slaSeuilRisqueJours' => ['required', 'integer', 'min:0', 'max:30'],
            'slaRelanceJours' => ['required', 'integer', 'min:1', 'max:30'],
            'slaEscaladeJours' => ['nullable', 'integer', 'min:1', 'max:365'],
            'slaParType' => ['array'],
            'slaParType.*' => ['nullable', 'integer', 'min:1', 'max:365'],
            'niveauConfidentialiteMax' => ['required', 'integer', 'min:1', 'max:20'],
            'scanResolutionMinimale' => ['required', 'integer', 'min:100', 'max:5000'],
            'ocrConfianceMinimale' => ['required', 'integer', 'min:0', 'max:100'],
            'ocrLongueurMinimaleTexte' => ['required', 'integer', 'min:0', 'max:1000'],
            'dashboardDelaiMoyenPeriodeJours' => ['required', 'integer', 'min:1', 'max:730'],
            'motDePasseExpirationJours' => ['required', 'integer', 'min:0', 'max:3650'],
        ], [], [
            'motDePasseExpirationJours' => __('validité du mot de passe'),
            'numeroReferencePrefixe' => __('préfixe'),
            'numeroReferenceChiffresSequence' => __('nombre de chiffres'),
            'numeroReferenceProchain' => __('prochain numéro'),
            'slaJoursDefaut' => __('délai par défaut'),
            'slaSeuilRisqueJours' => __('seuil de risque'),
            'slaRelanceJours' => __('délai de relance'),
            'slaEscaladeJours' => __('délai avant escalade'),
            'niveauConfidentialiteMax' => __('niveau de confidentialité maximum'),
            'scanResolutionMinimale' => __('résolution minimale'),
            'ocrConfianceMinimale' => __('confiance OCR minimale'),
            'ocrLongueurMinimaleTexte' => __('longueur de texte minimale'),
            'dashboardDelaiMoyenPeriodeJours' => __('période du délai moyen'),
            'dechargeNumeroPrefixe' => __('préfixe du numéro de décharge'),
            'dechargeNumeroChiffres' => __('chiffres du numéro de décharge'),
            'modeleDecharge.ville' => __('ville'),
            'modeleDecharge.titre' => __('titre'),
            'modeleDecharge.formule' => __('formule'),
            'modeleDecharge.cadre_remis' => __('cadre « remis par »'),
            'modeleDecharge.cadre_recu' => __('cadre « reçu par »'),
        ]);

        // Retire les lignes vides pour qu'un type sans valeur retombe sur le délai par défaut.
        $parType = collect($data['slaParType'])
            ->filter(fn ($valeur) => $valeur !== null && $valeur !== '')
            ->map(fn ($valeur) => (int) $valeur)
            ->all();

        $this->appliquerProchainNumero((int) $data['numeroReferenceProchain']);

        Parametre::actuel()->update([
            'numero_reference_prefixe' => strtoupper($data['numeroReferencePrefixe']),
            'numero_reference_chiffres_sequence' => (int) $data['numeroReferenceChiffresSequence'],
            'sla_jours_defaut' => (int) $data['slaJoursDefaut'],
            'sla_seuil_risque_jours' => (int) $data['slaSeuilRisqueJours'],
            'sla_relance_jours' => (int) $data['slaRelanceJours'],
            'sla_escalade_jours' => $data['slaEscaladeJours'] !== null && $data['slaEscaladeJours'] !== '' ? (int) $data['slaEscaladeJours'] : null,
            'sla_par_type' => $parType,
            'niveau_confidentialite_max' => (int) $data['niveauConfidentialiteMax'],
            'scan_resolution_minimale' => (int) $data['scanResolutionMinimale'],
            'ocr_confiance_minimale' => (int) $data['ocrConfianceMinimale'],
            'ocr_longueur_minimale_texte' => (int) $data['ocrLongueurMinimaleTexte'],
            'dashboard_delai_moyen_periode_jours' => (int) $data['dashboardDelaiMoyenPeriodeJours'],
            'mot_de_passe_expiration_jours' => (int) $data['motDePasseExpirationJours'],
            'decharge_numero_prefixe' => strtoupper($data['dechargeNumeroPrefixe']),
            'decharge_numero_chiffres' => (int) $data['dechargeNumeroChiffres'],
            'notifications_defaut' => array_map(
                fn (array $canaux) => array_map(fn ($active) => (bool) $active, $canaux),
                $data['notificationsDefaut'],
            ),
            'decharge_modele' => collect(Parametre::modeleDechargeParDefaut())->keys()
                ->mapWithKeys(fn ($champ) => [$champ => trim((string) ($data['modeleDecharge'][$champ] ?? ''))])
                ->all(),
        ]);

        // Ne change que l'affichage du prochain numéro, jamais ceux déjà générés.
        Parametre::invaliderCache();

        $this->numeroReferencePrefixe = strtoupper($data['numeroReferencePrefixe']);
        $this->dechargeNumeroPrefixe = strtoupper($data['dechargeNumeroPrefixe']);
        $this->numeroReferenceProchainInitial = $this->prochainNumeroReel();
        $this->numeroReferenceProchain = (string) $this->numeroReferenceProchainInitial;
        unset($this->apercuProchainNumero, $this->apercuNumeroDecharge);

        Flux::toast(variant: 'success', text: __('Paramètres enregistrés.'));
    }

    // Fixe le numéro d'ordre du prochain courrier, seulement si l'administrateur a changé le champ et sans jamais reculer :
    // un numéro déjà attribué ne doit pas être redonné.
    private function appliquerProchainNumero(int $souhaite): void
    {
        if ($souhaite === $this->numeroReferenceProchainInitial) {
            return;
        }

        $annee = (int) now()->year;

        DB::transaction(function () use ($souhaite, $annee) {
            $ligne = NumeroSequence::query()->lockForUpdate()->firstOrCreate(['annee' => $annee], ['dernier_numero' => 0]);

            if ($souhaite <= (int) $ligne->dernier_numero) {
                throw ValidationException::withMessages([
                    'numeroReferenceProchain' => __('Le prochain numéro doit être supérieur au dernier numéro déjà attribué (:dernier).', ['dernier' => $ligne->dernier_numero]),
                ]);
            }

            $ligne->update(['dernier_numero' => $souhaite - 1]);
        });
    }

    // Remet les textes d'origine dans le formulaire, sans les enregistrer.
    public function retablirModeleDecharge(): void
    {
        $this->verifierAcces();

        $this->modeleDecharge = Parametre::modeleDechargeParDefaut();
        $this->resetErrorBag();

        Flux::toast(variant: 'warning', text: __('Modèle par défaut rétabli dans le formulaire - cliquez sur « Enregistrer » pour l\'appliquer.'));
    }

    // ===== Modèles de documents (bordereau, accusé de réception, rapports) =====

    // Textes enregistrés par document (vides = texte par défaut) : [document => [champ => texte]].
    public array $modelesDocuments = [];

    // Document en cours de modification dans la fenêtre.
    public string $modeleEdite = '';

    private function chargerModelesDocuments(): void
    {
        $enregistres = Parametre::actuel()->modeles_documents ?? [];

        $this->modelesDocuments = collect(Parametre::MODELES_DOCUMENTS)->map(
            fn (array $modele, string $cle) => collect($modele['champs'])->map(
                fn (array $champ, string $nom) => (string) ($enregistres[$cle][$nom] ?? '')
            )->all()
        )->all();
    }

    public function ouvrirModeleDocument(string $cle): void
    {
        $this->verifierAcces();
        abort_unless(isset(Parametre::MODELES_DOCUMENTS[$cle]), 404);

        $this->chargerModelesDocuments();
        $this->modeleEdite = $cle;
        $this->resetErrorBag();

        Flux::modal('modele-document')->show();
    }

    public function enregistrerModeleDocument(): void
    {
        $this->verifierAcces();
        abort_unless(isset(Parametre::MODELES_DOCUMENTS[$this->modeleEdite]), 404);

        $cle = $this->modeleEdite;
        $regles = [];
        foreach (Parametre::MODELES_DOCUMENTS[$cle]['champs'] as $nom => [, , $max]) {
            $regles["modelesDocuments.{$cle}.{$nom}"] = ['nullable', 'string', 'max:'.$max];
        }
        $this->validate($regles);

        // Ne garde que ce qui diffère du texte par défaut : un champ vidé retrouve le texte d'origine.
        $enregistres = Parametre::actuel()->modeles_documents ?? [];
        $enregistres[$cle] = collect(Parametre::MODELES_DOCUMENTS[$cle]['champs'])->mapWithKeys(fn (array $champ, string $nom) => [
            $nom => trim((string) ($this->modelesDocuments[$cle][$nom] ?? '')),
        ])->filter(fn (string $texte, string $nom) => $texte !== '' && $texte !== Parametre::MODELES_DOCUMENTS[$cle]['champs'][$nom][1])->all();

        Parametre::actuel()->update(['modeles_documents' => $enregistres]);
        Parametre::invaliderCache();

        Flux::modal('modele-document')->close();
        Flux::toast(variant: 'success', text: __('Modèle du document enregistré : il s\'applique aux prochains PDF.'));
    }

    // Remet les textes d'origine du document en cours de modification.
    public function retablirModeleDocument(): void
    {
        $this->verifierAcces();
        abort_unless(isset(Parametre::MODELES_DOCUMENTS[$this->modeleEdite]), 404);

        foreach (array_keys(Parametre::MODELES_DOCUMENTS[$this->modeleEdite]['champs']) as $nom) {
            $this->modelesDocuments[$this->modeleEdite][$nom] = '';
        }

        Flux::toast(variant: 'warning', text: __('Textes d\'origine rétablis dans le formulaire - cliquez sur « Enregistrer » pour l\'appliquer.'));
    }

    // ===== Groupe B — actions sur les listes de référence =====

    private function creerValeurListe(string $type, string $valeur, string $proprieteAReinitialiser): void
    {
        $this->verifierAcces();

        // Valide sous le nom du champ saisi, pour que l'erreur s'affiche sous lui.
        $data = Validator::make(
            [$proprieteAReinitialiser => trim($valeur)],
            [$proprieteAReinitialiser => [
                'required', 'string', 'max:255',
                Rule::unique('listes_reference', 'valeur')->where('type', $type),
            ]],
            [],
            [$proprieteAReinitialiser => __('valeur')],
        )->validate();
        $data['valeur'] = $data[$proprieteAReinitialiser];

        $ordreMax = ListeReference::where('type', $type)->max('ordre');

        ListeReference::create([
            'type' => $type,
            'valeur' => $data['valeur'],
            'ordre' => $ordreMax === null ? 0 : $ordreMax + 1,
            'actif' => true,
            'protege' => false,
        ]);

        $this->reset($proprieteAReinitialiser);

        Flux::toast(variant: 'success', text: __('Valeur ajoutée.'));
    }

    public function ajouterTypeDocument(): void
    {
        $this->creerValeurListe(ListeReference::TYPE_DOCUMENT, $this->nouveauTypeDocument, 'nouveauTypeDocument');
    }

    public function ajouterModeReception(): void
    {
        $this->creerValeurListe(ListeReference::MODE_RECEPTION, $this->nouveauModeReception, 'nouveauModeReception');
    }

    public function ajouterPriorite(): void
    {
        $this->creerValeurListe(ListeReference::PRIORITE, $this->nouvellePriorite, 'nouvellePriorite');
    }

    public function ouvrirRenommage(int $id): void
    {
        $this->verifierAcces();

        $liste = ListeReference::findOrFail($id);

        if ($liste->protege) {
            return;
        }

        $this->renommageListeId = $liste->id;
        $this->renommageListeValeur = $liste->valeur;
    }

    public function annulerRenommage(): void
    {
        $this->reset('renommageListeId', 'renommageListeValeur');
    }

    public function enregistrerRenommage(): void
    {
        $this->verifierAcces();

        $liste = ListeReference::findOrFail($this->renommageListeId);

        // Refuse de renommer une valeur protégée, déjà masquée dans la vue.
        abort_if($liste->protege, 403);

        $data = Validator::make(
            ['renommageListeValeur' => trim($this->renommageListeValeur)],
            ['renommageListeValeur' => [
                'required', 'string', 'max:255',
                Rule::unique('listes_reference', 'valeur')->where('type', $liste->type)->ignore($liste->id),
            ]],
            [],
            ['renommageListeValeur' => __('valeur')],
        )->validate();
        $data['valeur'] = $data['renommageListeValeur'];

        $liste->update(['valeur' => $data['valeur']]);

        $this->reset('renommageListeId', 'renommageListeValeur');

        Flux::toast(variant: 'success', text: __('Valeur renommée.'));
    }

    // Retire la valeur des nouveaux formulaires sans toucher aux courriers existants, et garde toujours une valeur active par liste.
    public function basculerActif(int $id): void
    {
        $this->verifierAcces();

        $liste = ListeReference::findOrFail($id);

        if ($liste->actif) {
            $resteAuMoinsUneActive = ListeReference::where('type', $liste->type)
                ->where('actif', true)
                ->where('id', '!=', $liste->id)
                ->exists();

            if (! $resteAuMoinsUneActive) {
                Flux::toast(variant: 'danger', text: __('Impossible de désactiver la dernière valeur active de cette liste.'));

                return;
            }
        }

        $liste->update(['actif' => ! $liste->actif]);
    }

    public function deplacerValeur(int $id, string $direction): void
    {
        $this->verifierAcces();

        $liste = ListeReference::findOrFail($id);

        $voisin = ListeReference::where('type', $liste->type)
            ->where('ordre', $direction === 'haut' ? '<' : '>', $liste->ordre)
            ->orderBy('ordre', $direction === 'haut' ? 'desc' : 'asc')
            ->first();

        if (! $voisin) {
            return;
        }

        [$ordreListe, $ordreVoisin] = [$liste->ordre, $voisin->ordre];
        $liste->update(['ordre' => $ordreVoisin]);
        $voisin->update(['ordre' => $ordreListe]);
    }

    public function render()
    {
        return view('frontend::parametreSysteme');
    }
}
