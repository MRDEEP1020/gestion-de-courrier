<?php

namespace App\Livewire\Backend;

use App\Jobs\CalculerOccupationStockageJob;
use App\Jobs\ChiffrerFichiersExistantsJob;
use App\Jobs\RecalculerConservationJob;
use App\Jobs\SauvegarderDocumentsLocalementJob;
use App\Jobs\VerifierIntegriteFichiersJob;
use App\Livewire\Backend\Forms\CourrierForm;
use App\Models\Courrier;
use App\Models\CourrierConsultation;
use App\Models\CourrierHistorique;
use App\Models\DureeConservation;
use App\Models\EmpreinteFichier;
use App\Models\OccupationStockage;
use App\Models\Parametre;
use App\Models\PieceJointe;
use App\Models\TentativeConnexion;
use App\Services\ChiffrementFichiers;
use App\Services\ConservationService;
use App\Services\EtatSysteme;
use App\Services\SauvegardeLocale;
use App\Services\TentativesConnexion;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

// Page d'administration qui regroupe le journal des consultations, l'intégrité des fichiers, la conservation des archives et l'état du système.
#[Title('Sécurité & Audit')]
class SecuriteAudit extends Component
{
    use WithPagination;

    // Occupation de l'espace de stockage.
    public const ONGLETS = ['consultations', 'connexions', 'integrite', 'conservation', 'stockage', 'systeme'];

    #[Url]
    public string $onglet = 'consultations';

    // Filtres du journal, gardés sous forme de texte.
    #[Url]
    public string $recherche = '';

    #[Url]
    public string $action = '';

    #[Url]
    public string $du = '';

    #[Url]
    public string $au = '';

    // Durées de conservation.
    public string $dureeDefaut = '';

    public string $nouveauType = '';

    public string $nouvellesAnnees = '';

    // Archive sur laquelle porte l'action de la fenêtre.
    public ?int $courrierActionId = null;

    public string $actionConservation = '';

    public string $anneesProlongation = '1';

    public string $motif = '';

    public string $confirmation = '';

    public function mount(): void
    {
        $this->authorize('voirSecuriteAudit', Courrier::class);

        if (! in_array($this->onglet, self::ONGLETS, true)) {
            $this->onglet = 'consultations';
        }

        $this->dureeDefaut = (string) (Parametre::actuel()->conservation_annees_defaut ?? 10);
        $this->premierCalculStockage();
    }

    public function changerOnglet(string $onglet): void
    {
        if (in_array($onglet, self::ONGLETS, true)) {
            $this->onglet = $onglet;
            $this->resetPage();
            $this->premierCalculStockage();
        }
    }

    // ===== Stockage =====

    // Lance le premier calcul en arrière-plan, une seule fois.
    private function premierCalculStockage(): void
    {
        if ($this->onglet === 'stockage' && ! OccupationStockage::exists()) {
            CalculerOccupationStockageJob::dispatch();
        }
    }

    // Garde le dernier calcul et les précédents pour montrer l'évolution.
    #[Computed]
    public function stockage(): array
    {
        $calculs = OccupationStockage::latest('calcule_le')->limit(12)->get();

        return ['dernier' => $calculs->first(), 'historique' => $calculs];
    }

    public function calculerStockage(): void
    {
        $this->authorize('voirSecuriteAudit', Courrier::class);

        CalculerOccupationStockageJob::dispatch();

        Flux::toast(variant: 'success', text: __('Calcul lancé en tâche de fond : rouvrez cet onglet dans un instant pour le résultat.'));
    }

    // Copie de secours sur le PC, rangée par dossier dans des ZIP chiffrés.
    #[Computed]
    public function sauvegardeLocale(): array
    {
        $sauvegarde = app(SauvegardeLocale::class);
        $etat = Cache::get(SauvegardeLocale::CLE_ETAT);

        return [
            'active' => $sauvegarde->active(),
            'dossier' => $sauvegarde->racine(),
            'etat' => $etat,
            'le' => isset($etat['le']) ? Carbon::parse($etat['le']) : null,
        ];
    }

    public function lancerSauvegardeLocale(): void
    {
        $this->authorize('voirSecuriteAudit', Courrier::class);

        if (! app(SauvegardeLocale::class)->active()) {
            return;
        }

        SauvegarderDocumentsLocalementJob::dispatch();

        Flux::toast(variant: 'success', text: __('Mise à jour lancée en tâche de fond : rouvrez cet onglet dans un instant pour le résultat.'));
    }

    public function updated(string $nom): void
    {
        if (in_array($nom, ['recherche', 'action', 'du', 'au'], true)) {
            $this->resetPage();
        }
    }

    // ===== Consultations =====

    #[Computed]
    public function consultations()
    {
        return CourrierConsultation::query()
            ->with(['utilisateur:id,name', 'courrier' => fn ($q) => $q->withTrashed()->select('id', 'numero_reference')])
            ->when($this->recherche !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('courrier', fn ($c) => $c->withTrashed()->where('numero_reference', 'like', "%{$this->recherche}%"))
                ->orWhereHas('utilisateur', fn ($u) => $u->where('name', 'like', "%{$this->recherche}%"))))
            ->when(isset(CourrierConsultation::ACTIONS[$this->action]), fn ($q) => $q->where('action', $this->action))
            ->when($this->du !== '', fn ($q) => $q->whereDate('created_at', '>=', $this->du))
            ->when($this->au !== '', fn ($q) => $q->whereDate('created_at', '<=', $this->au))
            ->latest('created_at')->latest('id')
            ->paginate(20);
    }

    // ===== Tentatives de connexion =====

    #[Computed]
    public function connexions()
    {
        return TentativeConnexion::query()->with('utilisateur:id,name')
            ->when($this->recherche !== '', fn ($q) => $q->where('email', 'like', "%{$this->recherche}%"))
            ->when(isset(TentativeConnexion::RESULTATS[$this->action]), fn ($q) => $q->where('resultat', $this->action))
            ->when($this->du !== '', fn ($q) => $q->whereDate('created_at', '>=', $this->du))
            ->when($this->au !== '', fn ($q) => $q->whereDate('created_at', '<=', $this->au))
            ->latest('created_at')->latest('id')
            ->paginate(20, ['*'], 'connexionsPage');
    }

    // Liste les adresses actuellement bloquées avec la fin de leur blocage.
    #[Computed]
    public function comptesBloques(): array
    {
        $suivi = app(TentativesConnexion::class);

        return TentativeConnexion::where('resultat', TentativeConnexion::ECHEC)
            ->where('created_at', '>=', now()->subMinutes(TentativesConnexion::DUREE_MINUTES))
            ->distinct()->pluck('email')
            ->mapWithKeys(fn ($email) => [$email => $suivi->bloqueJusqua($email)])
            ->filter()->all();
    }

    public function debloquer(string $email): void
    {
        abort_unless(Auth::user()->hasPrivilege('utilisateurs.gerer'), 403);

        app(TentativesConnexion::class)->debloquer($email);
        unset($this->comptesBloques, $this->connexions);

        Flux::toast(variant: 'success', text: __('Compte débloqué : la personne peut se reconnecter.'));
    }

    // ===== Intégrité =====

    #[Computed]
    public function integrite(): array
    {
        $parStatut = EmpreinteFichier::query()->selectRaw('statut, count(*) as n')->groupBy('statut')->pluck('n', 'statut');
        $alertes = EmpreinteFichier::query()
            ->whereIn('statut', [EmpreinteFichier::STATUT_ALTEREE, EmpreinteFichier::STATUT_MANQUANT])
            ->orderByDesc('verifie_le')->limit(50)->get();

        $courrierDe = fn (EmpreinteFichier $e) => $e->fichier_type === EmpreinteFichier::TYPE_PIECE_JOINTE
            ? PieceJointe::whereKey($e->fichier_id)->value('courrier_id')
            : $e->fichier_id;

        $derniere = Cache::get(VerifierIntegriteFichiersJob::CLE_DERNIERE_VERIFICATION);

        return [
            'ok' => (int) ($parStatut[EmpreinteFichier::STATUT_OK] ?? 0),
            'alteree' => (int) ($parStatut[EmpreinteFichier::STATUT_ALTEREE] ?? 0),
            'manquant' => (int) ($parStatut[EmpreinteFichier::STATUT_MANQUANT] ?? 0),
            'detruit' => (int) ($parStatut[EmpreinteFichier::STATUT_DETRUIT] ?? 0),
            'derniereVerification' => $derniere ? Carbon::parse($derniere) : null,
            'alertes' => $alertes->map(fn (EmpreinteFichier $e) => [
                'empreinte' => $e,
                'courrier' => Courrier::withTrashed()->select('id', 'numero_reference')->find($courrierDe($e)),
            ])->all(),
        ];
    }

    public function lancerVerification(): void
    {
        $this->authorize('voirSecuriteAudit', Courrier::class);

        VerifierIntegriteFichiersJob::dispatch();

        Flux::toast(variant: 'success', text: __('Vérification lancée en tâche de fond : les résultats apparaîtront ici dès qu\'elle sera terminée.'));
    }

    // ===== Conservation =====

    #[Computed]
    public function durees()
    {
        return DureeConservation::orderBy('type_document')->get();
    }

    #[Computed]
    public function typesDocument(): array
    {
        return CourrierForm::typesDocument();
    }

    #[Computed]
    public function archivesEchues()
    {
        return Courrier::query()
            ->where('statut', 'archive')->where('gel_juridique', false)
            ->whereNotNull('conserver_jusqua')->whereDate('conserver_jusqua', '<=', today())
            ->orderBy('conserver_jusqua')
            ->paginate(15, ['*'], 'echuesPage');
    }

    #[Computed]
    public function archivesGelees()
    {
        return Courrier::query()->where('statut', 'archive')->where('gel_juridique', true)
            ->orderBy('conserver_jusqua')->limit(100)->get();
    }

    #[Computed]
    public function prochainesEcheances()
    {
        return Courrier::query()->where('statut', 'archive')->where('gel_juridique', false)
            ->whereDate('conserver_jusqua', '>', today())->orderBy('conserver_jusqua')->limit(10)->get();
    }

    // Reprend les archives sans échéance, faute de recalcul nocturne ou parce qu'elles datent d'avant la fonctionnalité.
    #[Computed]
    public function archivesSansEcheance(): int
    {
        return Courrier::where('statut', 'archive')->whereNull('conserver_jusqua')->count();
    }

    public function recalculerEcheances(): void
    {
        $this->authorize('gererConservation', Courrier::class);

        RecalculerConservationJob::dispatch();

        Flux::toast(variant: 'success', text: __('Recalcul lancé en tâche de fond : les échéances apparaîtront ici dès qu\'il sera terminé.'));
    }

    #[Computed]
    public function registreDestructions()
    {
        return CourrierHistorique::query()->where('action', 'destruction')
            ->with(['auteur:id,name', 'courrier' => fn ($q) => $q->withTrashed()->select('id', 'numero_reference', 'objet', 'type_document')])
            ->latest('created_at')->limit(100)->get();
    }

    public function enregistrerDureeDefaut(): void
    {
        $this->authorize('gererConservation', Courrier::class);
        $this->validate(['dureeDefaut' => ['required', 'integer', 'min:1', 'max:100']], [], ['dureeDefaut' => __('durée par défaut')]);

        Parametre::actuel()->update(['conservation_annees_defaut' => (int) $this->dureeDefaut]);
        Parametre::invaliderCache();
        RecalculerConservationJob::dispatch();

        Flux::toast(variant: 'success', text: __('Durée par défaut enregistrée : les échéances sont recalculées en tâche de fond.'));
    }

    public function ajouterDuree(): void
    {
        $this->authorize('gererConservation', Courrier::class);
        $this->validate([
            'nouveauType' => ['required', 'string', 'max:255'],
            'nouvellesAnnees' => ['required', 'integer', 'min:1', 'max:100'],
        ], [], ['nouveauType' => __('type de document'), 'nouvellesAnnees' => __('durée')]);

        DureeConservation::updateOrCreate(['type_document' => $this->nouveauType], ['annees' => (int) $this->nouvellesAnnees]);
        $this->reset('nouveauType', 'nouvellesAnnees');
        unset($this->durees);
        RecalculerConservationJob::dispatch();

        Flux::toast(variant: 'success', text: __('Durée enregistrée : les échéances sont recalculées en tâche de fond.'));
    }

    public function supprimerDuree(int $id): void
    {
        $this->authorize('gererConservation', Courrier::class);

        DureeConservation::whereKey($id)->delete();
        unset($this->durees);
        RecalculerConservationJob::dispatch();

        Flux::toast(variant: 'success', text: __('Durée retirée : ce type suit désormais la durée par défaut.'));
    }

    private const ACTIONS_CONSERVATION = ['prolonger', 'geler', 'degeler', 'detruire'];

    public function ouvrirAction(int $courrierId, string $action): void
    {
        $this->authorize('gererConservation', Courrier::class);

        if (! in_array($action, self::ACTIONS_CONSERVATION, true)) {
            return;
        }

        $this->reset('anneesProlongation', 'motif', 'confirmation');
        $this->resetValidation();
        $this->courrierActionId = self::archive($courrierId)->id;
        $this->actionConservation = $action;

        Flux::modal('action-conservation')->show();
    }

    // Ne retient que les archives, pour qu'un identifiant envoyé par le navigateur ne donne pas accès à un autre courrier.
    private static function archive(?int $id): Courrier
    {
        $courrier = $id ? Courrier::query()->where('statut', 'archive')->find($id) : null;
        abort_if($courrier === null, 404);

        return $courrier;
    }

    #[Computed]
    public function courrierAction(): ?Courrier
    {
        return $this->courrierActionId ? Courrier::query()->where('statut', 'archive')->find($this->courrierActionId) : null;
    }

    public function executerAction(ConservationService $conservation): void
    {
        abort_unless(in_array($this->actionConservation, self::ACTIONS_CONSERVATION, true), 404);

        $courrier = self::archive($this->courrierActionId);
        $this->authorize($this->actionConservation === 'detruire' ? 'detruire' : 'gererConservation', $this->actionConservation === 'detruire' ? $courrier : Courrier::class);

        $regles = ['motif' => ['required', 'string', 'min:5', 'max:500']];

        if ($this->actionConservation === 'prolonger') {
            $regles['anneesProlongation'] = ['required', 'integer', 'min:1', 'max:50'];
        }

        if ($this->actionConservation === 'detruire') {
            $regles['confirmation'] = ['required', 'in:'.$courrier->numero_reference];
        }

        $this->validate($regles, ['confirmation.in' => __('Saisissez exactement la référence :ref pour confirmer.', ['ref' => $courrier->numero_reference])], ['motif' => __('motif'), 'anneesProlongation' => __('durée')]);

        $auteur = Auth::user();

        try {
            match ($this->actionConservation) {
                'prolonger' => $conservation->prolonger($courrier, $auteur, (int) $this->anneesProlongation, $this->motif),
                'geler' => $conservation->geler($courrier, $auteur, true, $this->motif),
                'degeler' => $conservation->geler($courrier, $auteur, false, $this->motif),
                'detruire' => $conservation->detruire($courrier, $auteur, $this->motif),
            };
        } catch (RuntimeException $e) {
            report($e);
            Flux::toast(variant: 'danger', text: __('Action impossible : la situation de cette archive a changé, la liste vient d\'être actualisée.'));
            $this->fermerAction();

            return;
        }

        Flux::toast(variant: $this->actionConservation === 'detruire' ? 'warning' : 'success', text: match ($this->actionConservation) {
            'prolonger' => __('Conservation prolongée.'),
            'geler' => __('Archive placée sous gel juridique.'),
            'degeler' => __('Gel juridique levé.'),
            'detruire' => __('Archive détruite : la décision est inscrite au registre des destructions.'),
        });

        $this->fermerAction();
    }

    private function fermerAction(): void
    {
        Flux::modal('action-conservation')->close();
        $this->reset('courrierActionId', 'actionConservation', 'anneesProlongation', 'motif', 'confirmation');
        unset($this->archivesEchues, $this->archivesGelees, $this->prochainesEcheances, $this->registreDestructions, $this->courrierAction);
    }

    // ===== Système =====

    #[Computed]
    public function systeme(): array
    {
        return [
            'battement' => EtatSysteme::dernierBattement(),
            'planificateurActif' => EtatSysteme::planificateurActif(),
            'sauvegarde' => EtatSysteme::etatSauvegarde(),
            'archivesSansPdfa' => Courrier::where('statut', 'archive')->whereNull('fichier_pdfa_path')->where('fichier_path', 'like', '%.pdf')->count(),
            'ghostscript' => filled(config('services.ghostscript.binary')),
            // Chiffrement des fichiers au repos.
            'cleChiffrement' => app(ChiffrementFichiers::class)->cleConfiguree(),
            'chiffrementExistants' => Cache::get(ChiffrerFichiersExistantsJob::CLE_ETAT),
            // Rotation de la clé, avec les anciennes clés conservées.
            'clesFichiersPrecedentes' => app(ChiffrementFichiers::class)->idsClesPrecedentes(),
            // Réglages du fichier d'environnement qui exposent l'application s'ils sont mal positionnés en production.
            'configuration' => [
                'production' => app()->isProduction(),
                'environnement' => app()->environment(),
                'debug' => (bool) config('app.debug'),
                'https' => (bool) config('app.force_https'),
                'enCache' => app()->configurationIsCached(),
                'motDePasseSauvegardeFaible' => ($mdp = (string) config('services.sauvegarde_locale.mot_de_passe')) !== '' && mb_strlen($mdp) < 12,
            ],
        ];
    }

    // Chiffre en arrière-plan les fichiers encore en clair, après vérification de chacun.
    public function chiffrerExistants(): void
    {
        $this->authorize('gererConservation', Courrier::class);

        ChiffrerFichiersExistantsJob::dispatch();

        Flux::toast(variant: 'success', text: __('Chiffrement des fichiers existants lancé en tâche de fond : le bilan apparaîtra ici.'));
    }

    public function render()
    {
        return view('frontend::securiteAudit');
    }
}
