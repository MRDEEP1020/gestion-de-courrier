<?php

namespace App\Livewire\Backend;

use App\Models\Affectation;
use App\Models\Courrier;
use App\Models\Decharge;
use App\Models\DossierClassement;
use App\Models\Service;
use App\Models\TransfertService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

// Permet de choisir un rapport, ses critères, puis de générer le PDF ou le CSV selon ce que l'utilisateur peut voir.
#[Title('Rapports')]
class Rapports extends Component
{
    /** Rapports proposés : clé => [titre, description, famille]. */
    public const RAPPORTS = [
        'liste' => ['Liste des courriers', 'Tous les courriers qui correspondent aux critères.', 'courriers'],
        'retard' => ['Courriers en retard', 'Courriers en cours dont l\'échéance est dépassée.', 'courriers'],
        'attente' => ['Courriers en attente', 'En attente de transfert, de transfert en cours ou d\'information.', 'courriers'],
        'urgents' => ['Courriers urgents', 'Courriers de priorité urgente.', 'courriers'],
        'traites' => ['Courriers traités', 'Courriers dont le traitement est terminé.', 'courriers'],
        'archives' => ['Courriers archivés', 'Courriers versés aux archives.', 'courriers'],
        'transferts' => ['Transferts aux services', 'Tous les transferts de courriers vers les services.', 'transferts'],
        'transferts_attente' => ['Transferts en attente', 'Transferts que le service n\'a pas encore acceptés ni refusés.', 'transferts'],
        'transferts_refuses' => ['Transferts refusés', 'Transferts refusés par le service, avec le motif.', 'transferts'],
        'affectations' => ['Affectations', 'Courriers affectés à un collaborateur.', 'affectations'],
        // Décharges de remise : créées quand un service accepte un courrier, pour la remise de l'original papier (ACC-…).
        'decharges' => ['Décharges de remise', 'Décharges créées à l\'acceptation d\'un courrier : remise de l\'original et signature.', 'decharges'],
        'decharges_a_completer' => ['Décharges à compléter', 'Original pas encore remis, ou réception pas encore signée.', 'decharges'],
        // Emprunts d'archives (Module 9) : originaux archivés sortis puis rendus.
        'emprunts' => ['Emprunts d\'archives', 'Originaux archivés empruntés.', 'decharges'],
        'emprunts_ouverts' => ['Originaux non rendus', 'Emprunts dont l\'original n\'est pas encore revenu.', 'decharges'],
        'dossiers' => ['Dossiers de classement', 'Dossiers accessibles, avec leur nombre de courriers.', 'dossiers'],
    ];

    public const STATUTS_ATTENTE = ['en_attente_de_transfert', 'en_cours_de_transfert', 'en_attente_information'];

    /**
     * Rapports qui décrivent la situation du jour : tout ce qui est en attente ou en retard AUJOURD'HUI, quelle que soit
     * la date de réception (2026-11-26 : avec le filtre « du 1er du mois à aujourd'hui », 2 courriers en attente et
     * 4 retards reçus en octobre n'apparaissaient pas). La période ne s'y applique donc pas.
     */
    public const RAPPORTS_DU_JOUR = ['attente', 'retard'];

    /** Au-delà, le PDF devient trop lourd : on le plafonne et on le dit dans le document. */
    public const LIMITE_PDF = 1000;

    #[Url]
    public string $rapport = 'liste';

    #[Url]
    public string $dateDebut = '';

    #[Url]
    public string $dateFin = '';

    #[Url]
    public string $service = '';

    #[Url]
    public string $sens = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $priorite = '';

    #[Url]
    public string $statut = '';

    #[Url]
    public string $confidentialite = '';

    /** Auteur de l'action : transféré par (transferts) ou affecté par (affectations). */
    #[Url]
    public string $personne = '';

    /** Dossier parent (rapport des dossiers). */
    #[Url]
    public string $dossier = '';

    /** Décharges de remise : original papier remis (« oui ») ou à remettre (« non »). */
    #[Url]
    public string $remis = '';

    /** Décharges de remise : réception signée (« oui ») ou non signée (« non »). */
    #[Url]
    public string $signe = '';

    /** Sous-menus du menu « Rapports » : famille => libellé. */
    public const FAMILLES = [
        'courriers' => 'Courriers', 'transferts' => 'Transferts', 'affectations' => 'Affectations',
        'decharges' => 'Décharges', 'dossiers' => 'Dossiers de classement',
    ];

    /** Famille affichée, donnée par l'adresse (/rapports/transferts). */
    public string $categorie = 'courriers';

    /** Une permission par famille de rapports (« statistiques.rapports_transferts », etc.). */
    public static function privilege(string $famille): string
    {
        return 'statistiques.rapports_'.$famille;
    }

    /** Familles que l'utilisateur a le droit d'ouvrir. */
    public static function famillesAutorisees(?\App\Models\User $user): array
    {
        return array_values(array_filter(array_keys(self::FAMILLES), fn ($f) => (bool) $user?->hasPrivilege(self::privilege($f))));
    }

    public function mount(?string $famille = null): void
    {
        // Sans famille dans l'adresse : la première famille autorisée (sinon 403).
        $famille ??= self::famillesAutorisees(Auth::user())[0] ?? 'courriers';
        abort_unless(isset(self::FAMILLES[$famille]), 404);
        abort_unless(Auth::user()?->hasPrivilege(self::privilege($famille)), 403);
        $this->categorie = $famille;
        if ((self::RAPPORTS[$this->rapport][2] ?? null) !== $famille) {
            $this->rapport = (string) array_key_first(array_filter(self::RAPPORTS, fn ($r) => $r[2] === $famille));
        }
        $this->dateDebut = $this->dateDebut ?: now()->startOfMonth()->format('Y-m-d');
        $this->dateFin = $this->dateFin ?: now()->format('Y-m-d');
    }

    public function peutExporter(): bool
    {
        return (bool) Auth::user()?->hasPrivilege(self::privilege($this->categorie));
    }

    /** Une clé inconnue (adresse modifiée à la main) retombe sur la liste des courriers. */
    private function cle(): string
    {
        return (self::RAPPORTS[$this->rapport][2] ?? null) === $this->categorie
            ? $this->rapport
            : (string) array_key_first(array_filter(self::RAPPORTS, fn ($r) => $r[2] === $this->categorie));
    }

    public function famille(): string
    {
        return self::RAPPORTS[$this->cle()][2];
    }

    private function estSituationDuJour(): bool
    {
        return in_array($this->cle(), self::RAPPORTS_DU_JOUR, true);
    }

    /** Pour la page : remplace les dates par la mention « situation à ce jour ». */
    #[Computed]
    public function situationDuJour(): bool
    {
        return $this->estSituationDuJour();
    }

    /** « Aujourd'hui », « 1 jour », « 12 jours » depuis une date. */
    private static function anciennete(?\Carbon\CarbonInterface $date): ?string
    {
        if (! $date) {
            return null;
        }

        $jours = max(0, (int) $date->copy()->startOfDay()->diffInDays(today()));

        return match (true) {
            $jours === 0 => __('Aujourd\'hui'),
            $jours === 1 => __('1 jour'),
            default => __(':n jours', ['n' => $jours]),
        };
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset(['service', 'sens', 'type', 'priorite', 'statut', 'confidentialite', 'personne', 'dossier', 'remis', 'signe']);
        $this->dateDebut = '';
        $this->dateFin = '';
    }

    private function date(string $valeur): ?\Illuminate\Support\Carbon
    {
        try {
            return $valeur === '' ? null : \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $valeur)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Applique la fenêtre de dates à une colonne. */
    private function dates($q, string $colonne)
    {
        ($debut = $this->date($this->dateDebut)) && $q->whereDate($colonne, '>=', $debut);
        ($fin = $this->date($this->dateFin)) && $q->whereDate($colonne, '<=', $fin);

        return $q;
    }

    private function courriers()
    {
        $q = Courrier::query()->visiblePar(Auth::user());

        // Situation du jour (en attente, en retard) : toutes les dates de réception.
        if (! $this->estSituationDuJour()) {
            $this->dates($q, 'courriers.date_mouvement');
        }

        $q->when($this->service !== '', fn ($r) => $r->where('courriers.service_id', (int) $this->service))
            ->when(in_array($this->sens, ['entrant', 'sortant'], true), fn ($r) => $r->where('courriers.sens', $this->sens))
            ->when($this->type !== '', fn ($r) => $r->where('courriers.type_document', $this->type))
            ->when(in_array($this->priorite, ['basse', 'normale', 'haute', 'urgente'], true), fn ($r) => $r->where('courriers.priorite', $this->priorite))
            ->when(isset(Courrier::LIBELLES_STATUT[$this->statut]), fn ($r) => $r->where('courriers.statut', $this->statut))
            ->when(ctype_digit($this->confidentialite) && (int) $this->confidentialite >= 1, fn ($r) => $r->where('courriers.confidentialite', (int) $this->confidentialite));

        match ($this->cle()) {
            'retard' => $q->enRetard(),
            'attente' => $q->whereIn('courriers.statut', self::STATUTS_ATTENTE),
            'urgents' => $q->where('courriers.priorite', 'urgente'),
            'traites' => $q->where('courriers.statut', 'traite'),
            'archives' => $q->where('courriers.statut', 'archive'),
            default => null,
        };

        return $q;
    }

    /** Courriers visibles de l'utilisateur, pour borner les transferts, affectations et décharges. */
    private function visibles(): \Closure
    {
        return fn ($c) => $c->visiblePar(Auth::user())
            ->when($this->service !== '', fn ($r) => $r->where('courriers.service_id', (int) $this->service));
    }

    /**
     * Le rapport courant : requête, colonnes, transformation d'une ligne et chiffres du pied.
     *
     * @return array{requete: mixed, colonnes: array<int, string>, ligne: \Closure, ordre: array<int, string>, totaux: \Closure}
     */
    private function jeu(): array
    {
        $statutTransfert = fn (string $s) => match ($s) {
            TransfertService::ACCEPTE => __('Accepté'), TransfertService::REFUSE => __('Refusé'), default => __('En attente'),
        };
        switch ($this->famille()) {
            case 'transferts':
                $q = $this->dates(TransfertService::query()->whereHas('courrier', fn ($c) => $c->visiblePar(Auth::user())), 'transferts_service.created_at')
                    ->when($this->service !== '', fn ($r) => $r->where('transferts_service.service_id', (int) $this->service))
                    ->when(in_array($this->statut, [TransfertService::EN_ATTENTE, TransfertService::ACCEPTE, TransfertService::REFUSE], true), fn ($r) => $r->where('transferts_service.statut', $this->statut))
                    ->when(ctype_digit($this->personne), fn ($r) => $r->where('transferts_service.transfere_par_id', (int) $this->personne))
                    ->with(['courrier:id,numero_reference,objet', 'service:id,nom', 'transferePar:id,name']);
                match ($this->cle()) {
                    'transferts_attente' => $q->where('statut', TransfertService::EN_ATTENTE),
                    'transferts_refuses' => $q->where('statut', TransfertService::REFUSE),
                    default => null,
                };

                return [
                    'requete' => $q, 'ordre' => ['transferts_service.created_at', 'transferts_service.id'],
                    'colonnes' => [__('N° de référence'), __('Date'), __('Objet'), __('Service destinataire'), __('Transféré par'), __('Statut'), __('Motif de refus')],
                    'ligne' => fn (TransfertService $t) => [$t->courrier?->numero_reference, $t->created_at?->format('d/m/Y'), $t->courrier?->objet, $t->service?->nom, $t->transferePar?->name, $statutTransfert((string) $t->statut), $t->motif_refus],
                    'totaux' => fn ($q) => [
                        [__('Transferts'), (clone $q)->count(), null],
                        [__('Acceptés'), (clone $q)->where('statut', TransfertService::ACCEPTE)->count(), '#16A34A'],
                        [__('En attente'), (clone $q)->where('statut', TransfertService::EN_ATTENTE)->count(), '#F59E0B'],
                        [__('Refusés'), (clone $q)->where('statut', TransfertService::REFUSE)->count(), '#DC2626'],
                    ],
                ];

            case 'affectations':
                $q = $this->dates(Affectation::query()->whereHas('courrier', $this->visibles()), 'affectations.created_at')
                    ->when(ctype_digit($this->personne), fn ($r) => $r->where('affectations.affecte_par_id', (int) $this->personne))
                    ->when(in_array($this->priorite, ['basse', 'normale', 'haute', 'urgente'], true), fn ($r) => $r->whereHas('courrier', fn ($c) => $c->where('courriers.priorite', $this->priorite)))
                    ->with(['courrier:id,numero_reference,objet,priorite', 'collaborateur:id,name', 'affectePar:id,name']);

                return [
                    'requete' => $q, 'ordre' => ['affectations.created_at', 'affectations.id'],
                    'colonnes' => [__('N° de référence'), __('Date'), __('Objet'), __('Collaborateur'), __('Affecté par'), __('Priorité'), __('Motif de réaffectation')],
                    'ligne' => fn (Affectation $a) => [$a->courrier?->numero_reference, $a->created_at?->format('d/m/Y'), $a->courrier?->objet, $a->collaborateur?->name, $a->affectePar?->name, $a->courrier?->priorite ? __(ucfirst((string) $a->courrier->priorite)) : null, $a->motif_reaffectation],
                    'totaux' => fn ($q) => [
                        [__('Affectations'), (clone $q)->count(), null],
                        [__('Collaborateurs'), (clone $q)->distinct()->count('user_id'), null],
                        [__('Courriers'), (clone $q)->distinct()->count('courrier_id'), null],
                    ],
                ];

            case 'decharges':
                // Décharges de remise : un transfert accepté porte le numéro de décharge, la remise de l'original et sa signature.
                if (in_array($this->cle(), ['decharges', 'decharges_a_completer'], true)) {
                    $q = $this->dates(TransfertService::query()->where('transferts_service.statut', TransfertService::ACCEPTE)
                        ->whereNotNull('transferts_service.numero_decharge')
                        ->whereHas('courrier', $this->visibles()), 'transferts_service.decide_le')
                        ->with(['courrier:id,numero_reference,objet', 'service:id,nom', 'decidePar:id,name']);
                    // Filtres lus sur les colonnes du PDF : original remis ou non, réception signée ou non, acceptée par.
                    $q->when($this->remis === 'oui', fn ($r) => $r->whereNotNull('transferts_service.original_remis_le'))
                        ->when($this->remis === 'non', fn ($r) => $r->whereNull('transferts_service.original_remis_le'))
                        ->when($this->signe === 'oui', fn ($r) => $r->whereNotNull('transferts_service.reception_signee_le'))
                        ->when($this->signe === 'non', fn ($r) => $r->whereNull('transferts_service.reception_signee_le'))
                        ->when(ctype_digit($this->personne), fn ($r) => $r->where('transferts_service.decide_par_id', (int) $this->personne));
                    $this->cle() === 'decharges_a_completer' && $q->where(fn ($r) => $r->whereNull('transferts_service.original_remis_le')->orWhereNull('transferts_service.reception_signee_le'));

                    return [
                        'requete' => $q, 'ordre' => ['transferts_service.decide_le', 'transferts_service.id'],
                        'colonnes' => [__('N° de décharge'), __('N° de courrier'), __('Objet'), __('Service'), __('Acceptée par'), __('Acceptée le'), __('Original remis le'), __('Réception signée le')],
                        'ligne' => fn (TransfertService $t) => [
                            $t->numero_decharge, $t->courrier?->numero_reference, $t->courrier?->objet, $t->service?->nom, $t->decidePar?->name,
                            $t->decide_le?->format('d/m/Y'), $t->original_remis_le?->format('d/m/Y') ?? __('À remettre'), $t->reception_signee_le?->format('d/m/Y') ?? __('À signer'),
                        ],
                        'totaux' => fn ($q) => [
                            [__('Décharges'), (clone $q)->count(), null],
                            [__('Complètes'), (clone $q)->whereNotNull('transferts_service.original_remis_le')->whereNotNull('transferts_service.reception_signee_le')->count(), '#16A34A'],
                            [__('Original à remettre'), (clone $q)->whereNull('transferts_service.original_remis_le')->count(), '#DC2626'],
                            [__('Réception à signer'), (clone $q)->whereNotNull('transferts_service.original_remis_le')->whereNull('transferts_service.reception_signee_le')->count(), '#B45309'],
                        ],
                    ];
                }

                // Emprunts d'archives (ancien rapport « Décharges d'archives »).
                $q = $this->dates(Decharge::query()->whereHas('courrier', $this->visibles()), 'decharges.emprunte_le')
                    ->with(['courrier:id,numero_reference,objet', 'emprunteur:id,name', 'emisPar:id,name']);
                $q->when($this->statut === 'rendu', fn ($r) => $r->whereNotNull('decharges.rendu_le'))
                    ->when($this->statut === 'non_rendu', fn ($r) => $r->whereNull('decharges.rendu_le'));
                $this->cle() === 'emprunts_ouverts' && $q->whereNull('rendu_le');

                return [
                    'requete' => $q, 'ordre' => ['decharges.emprunte_le', 'decharges.id'],
                    'colonnes' => [__('N° de décharge'), __('N° de courrier'), __('Objet'), __('Emprunteur'), __('Émise par'), __('Emprunté le'), __('Rendu le')],
                    'ligne' => fn (Decharge $d) => [$d->numero_reference, $d->courrier?->numero_reference, $d->courrier?->objet, $d->emprunteur?->name, $d->emisPar?->name, $d->emprunte_le?->format('d/m/Y'), $d->rendu_le?->format('d/m/Y') ?? __('Non rendu')],
                    'totaux' => fn ($q) => [
                        [__('Décharges'), (clone $q)->count(), null],
                        [__('Rendues'), (clone $q)->whereNotNull('rendu_le')->count(), '#16A34A'],
                        [__('Non rendues'), (clone $q)->whereNull('rendu_le')->count(), '#DC2626'],
                    ],
                ];

            case 'dossiers':
                $user = Auth::user();
                $q = $this->dates(DossierClassement::query(), 'dossiers_classement.created_at')
                    ->when(! $user->hasPrivilege('dossiers_classement.gerer_tout'), fn ($r) => $r->where(fn ($r) => $r
                        ->where('cree_par_id', $user->id)->orWhere('responsable_id', $user->id)
                        ->orWhereHas('utilisateursAutorises', fn ($r) => $r->where('users.id', $user->id))))
                    ->when($this->service !== '', fn ($r) => $r->where('service_id', (int) $this->service))
                    ->when($this->statut !== '', fn ($r) => $r->where('dossiers_classement.statut', $this->statut))
                    ->when(ctype_digit($this->dossier), fn ($r) => $r->where('dossiers_classement.parent_id', (int) $this->dossier))
                    ->with(['parent:id,nom', 'service:id,nom', 'responsable:id,name'])->withCount('courriers');

                return [
                    'requete' => $q, 'ordre' => ['dossiers_classement.nom', 'dossiers_classement.id'], 'asc' => true,
                    'colonnes' => [__('Dossier'), __('Dossier parent'), __('Service'), __('Responsable'), __('Courriers'), __('Statut'), __('Localisation physique')],
                    'ligne' => fn (DossierClassement $d) => [$d->nom, $d->parent?->nom, $d->service?->nom, $d->responsable?->name, $d->courriers_count, $d->statut, $d->reference_localisation_physique],
                    'totaux' => fn ($q) => [
                        [__('Dossiers'), (clone $q)->count(), null],
                        [__('Courriers rangés'), (int) (clone $q)->get()->sum('courriers_count'), null],
                    ],
                ];
        }

        // Courriers en attente (2026-11-26) : depuis combien de temps ils attendent remplace le sens, et les totaux disent
        // qui doit agir (bureau courrier pour transférer, service pour accepter, information attendue).
        $attente = $this->cle() === 'attente';

        return [
            'requete' => $this->courriers()->with('service:id,nom'), 'ordre' => ['courriers.date_mouvement', 'courriers.id'],
            'colonnes' => $attente
                ? [__('N° de référence'), __('Reçu le'), __('Objet'), __('Type'), __('Service'), __('Priorité'), __('Statut'), __('Reçu il y a'), __('Échéance')]
                : [__('N° de référence'), __('Date'), __('Sens'), __('Objet'), __('Type'), __('Service'), __('Priorité'), __('Statut'), __('Échéance')],
            'ligne' => function (Courrier $c) use ($attente) {
                $service = $c->service?->nom ?? ($c->statut === 'en_attente_de_transfert' ? __('Non transféré') : null);
                $priorite = $c->priorite ? __(ucfirst((string) $c->priorite)) : null;
                // « EN RETARD » est repris en rouge par le rapport PDF.
                $echeance = trim(($c->echeanceAffichee() ?? '').($c->estEnRetard() ? ' '.mb_strtoupper(__('En retard')) : ''));

                return $attente
                    ? [$c->numero_reference, optional($c->date_mouvement)->format('d/m/Y'), $c->objet, $c->type_document, $service, $priorite,
                        Courrier::libelleStatut($c->statut), self::anciennete($c->date_mouvement), $echeance]
                    : [$c->numero_reference, optional($c->date_mouvement)->format('d/m/Y'), $c->sens === 'sortant' ? __('Sortant') : __('Entrant'),
                        $c->objet, $c->type_document, $service, $priorite, Courrier::libelleStatut($c->statut), $echeance];
            },
            'totaux' => $attente ? fn ($q) => [
                [__('En attente'), (clone $q)->count(), null],
                [__('À transférer'), (clone $q)->where('courriers.statut', 'en_attente_de_transfert')->count(), '#B45309'],
                [__('À accepter par le service'), (clone $q)->where('courriers.statut', 'en_cours_de_transfert')->count(), '#B45309'],
                [__('Information attendue'), (clone $q)->where('courriers.statut', 'en_attente_information')->count(), null],
                [__('En retard'), ($r = (clone $q)->enRetard()->count()), $r ? '#DC2626' : '#16A34A'],
            ] : fn ($q) => [
                [__('Courriers'), (clone $q)->count(), null],
                [__('Entrants'), (clone $q)->where('courriers.sens', 'entrant')->count(), null],
                [__('Sortants'), (clone $q)->where('courriers.sens', 'sortant')->count(), null],
                [__('En retard'), ($r = (clone $q)->enRetard()->count()), $r ? '#DC2626' : '#16A34A'],
                [__('Urgents'), ($u = (clone $q)->where('courriers.priorite', 'urgente')->count()), $u ? '#DC2626' : '#16A34A'],
            ],
        ];
    }

    #[Computed]
    public function total(): int
    {
        return $this->jeu()['requete']->count();
    }

    /** Chiffres du rapport avec les filtres choisis : les mêmes que ceux du pied du PDF. */
    #[Computed]
    public function chiffres(): array
    {
        $jeu = $this->jeu();

        return ($jeu['totaux'])($jeu['requete']);
    }

    /** Colonnes du rapport comparées en graphique, par rapport : [titre de la colonne => forme]. */
    private function colonnesComparees(): array
    {
        return match (true) {
            $this->famille() === 'transferts' => [__('Service destinataire') => 'barres', __('Statut') => 'anneau'],
            $this->famille() === 'affectations' => [__('Collaborateur') => 'barres', __('Priorité') => 'anneau'],
            $this->famille() === 'dossiers' => [__('Service') => 'barres', __('Responsable') => 'anneau'],
            in_array($this->cle(), ['emprunts', 'emprunts_ouverts'], true) => [__('Emprunteur') => 'barres', __('Émise par') => 'anneau'],
            $this->famille() === 'decharges' => [__('Service') => 'barres', __('Acceptée par') => 'anneau'],
            default => [__('Service') => 'barres', __('Statut') => 'anneau'],
        };
    }

    /**
     * Répartitions des lignes du rapport, calculées sur les mêmes lignes (et les mêmes droits) que l'export.
     *
     * @return array<int, array{titre: string, forme: string, donnees: array<string, int>}>
     */
    #[Computed]
    public function graphiques(): array
    {
        $jeu = $this->jeu();
        $lignes = (clone $jeu['requete'])->limit(self::LIMITE_PDF)->get()->map($jeu['ligne']);
        $liste = [];

        foreach ($this->colonnesComparees() as $colonne => $forme) {
            $index = array_search($colonne, $jeu['colonnes'], true);
            if ($index === false || $lignes->isEmpty()) {
                continue;
            }

            $repartition = $lignes->countBy(fn (array $l) => (string) ($l[$index] ?: __('Non renseigné')))->sortDesc();
            if ($forme === 'barres' && $repartition->count() > 8) {
                $repartition = $repartition->take(7)->put(__('Autres'), $repartition->slice(7)->sum());
            }

            $liste[] = ['titre' => __(':colonne : répartition', ['colonne' => $colonne]), 'forme' => $forme, 'donnees' => $repartition->all()];
        }

        return $liste;
    }

    #[Computed]
    public function services()
    {
        return Service::orderBy('nom')->get(['id', 'nom']);
    }

    #[Computed]
    public function typesDisponibles(): array
    {
        return Courrier::query()->visiblePar(Auth::user())->whereNotNull('type_document')
            ->distinct()->orderBy('type_document')->pluck('type_document')->all();
    }

    #[Computed]
    public function utilisateurs()
    {
        return \App\Models\User::orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function dossiersDisponibles()
    {
        $user = Auth::user();

        return DossierClassement::query()
            ->when(! $user->hasPrivilege('dossiers_classement.gerer_tout'), fn ($q) => $q->where(fn ($q) => $q
                ->where('cree_par_id', $user->id)->orWhere('responsable_id', $user->id)
                ->orWhereHas('utilisateursAutorises', fn ($q) => $q->where('users.id', $user->id))))
            ->orderBy('nom')->get(['id', 'nom']);
    }

    #[Computed]
    public function statutsDossier(): array
    {
        return DossierClassement::query()->distinct()->orderBy('statut')->pluck('statut')->all();
    }

    private function entete(): array
    {
        $debut = $this->date($this->dateDebut);
        $fin = $this->date($this->dateFin);
        $courriers = $this->famille() === 'courriers';

        return [
            'titre' => __(self::RAPPORTS[$this->cle()][0]),
            'periode' => match (true) {
                $courriers && $this->estSituationDuJour() => __('Situation au :date (toutes dates de réception)', ['date' => now()->format('d/m/Y')]),
                $debut && $fin => __('Du :a au :b', ['a' => $debut->format('d/m/Y'), 'b' => $fin->format('d/m/Y')]),
                (bool) $debut => __('Depuis le :a', ['a' => $debut->format('d/m/Y')]),
                (bool) $fin => __('Jusqu\'au :b', ['b' => $fin->format('d/m/Y')]),
                default => __('Toute la période'),
            },
            'service' => $this->service !== '' ? ($this->services->firstWhere('id', (int) $this->service)?->nom ?? '') : __('Tous les services'),
            'filtres' => collect([
                in_array($this->sens, ['entrant', 'sortant'], true) && $courriers ? __('Sens').' : '.$this->sens : null,
                $this->type !== '' && $courriers ? __('Type').' : '.$this->type : null,
                $this->priorite !== '' ? __('Priorité').' : '.__(ucfirst($this->priorite)) : null,
                $this->statut !== '' ? __('Statut').' : '.__(Courrier::LIBELLES_STATUT[$this->statut] ?? str_replace('_', ' ', $this->statut)) : null,
                $this->confidentialite !== '' && $courriers ? __('Confidentialité').' : '.$this->confidentialite : null,
                ctype_digit($this->personne) ? __('Par').' : '.($this->utilisateurs->firstWhere('id', (int) $this->personne)?->name) : null,
                $this->categorie === 'decharges' && in_array($this->remis, ['oui', 'non'], true) ? __('Original').' : '.($this->remis === 'oui' ? __('remis') : __('à remettre')) : null,
                $this->categorie === 'decharges' && in_array($this->signe, ['oui', 'non'], true) ? __('Réception').' : '.($this->signe === 'oui' ? __('signée') : __('non signée')) : null,
                ctype_digit($this->dossier) ? __('Dossier').' : '.($this->dossiersDisponibles->firstWhere('id', (int) $this->dossier)?->nom) : null,
            ])->filter()->implode(' · '),
            'par' => Auth::user()->name,
            'le' => now()->format('d/m/Y H:i'),
        ];
    }

    private function trier($q, array $jeu)
    {
        $sens = ($jeu['asc'] ?? false) ? 'asc' : 'desc';

        return $q->orderBy($jeu['ordre'][0], $sens)->orderBy($jeu['ordre'][1], $sens);
    }

    private function documentPdf(): \Barryvdh\DomPDF\PDF
    {
        abort_unless($this->peutExporter(), 403);

        $jeu = $this->jeu();
        $total = $jeu['requete']->count();
        $lignes = $this->trier(clone $jeu['requete'], $jeu)->limit(self::LIMITE_PDF)->get()->map($jeu['ligne'])->all();

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.rapport-liste', [
            'entete' => $this->entete(),
            'colonnes' => $jeu['colonnes'],
            'lignes' => $lignes,
            'total' => $total,
            'totaux' => ($jeu['totaux'])($jeu['requete']),
            'tronque' => $total > self::LIMITE_PDF,
            'limite' => self::LIMITE_PDF,
        ])->setPaper('a4', 'portrait');
    }

    // Titre du rapport choisi, pour l'onglet de la visionneuse PDF.
    public function titreRapport(): string
    {
        return __(self::RAPPORTS[$this->cle()][0]);
    }

    // Affiche le PDF dans le navigateur (adresse rapports.pdf.fichier) : rafraîchir la page le régénère avec les données du moment.
    public function pdf(): \Illuminate\Http\Response
    {
        return response($this->documentPdf()->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="rapport-'.$this->cle().'-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }

    // Adresse du PDF avec les critères en cours de la page, ouverte dans un nouvel onglet par le bouton « Générer le PDF ».
    #[Computed]
    public function adressePdf(): string
    {
        return route('rapports.pdf', ['famille' => $this->categorie] + array_filter([
            'rapport' => $this->cle(), 'dateDebut' => $this->dateDebut, 'dateFin' => $this->dateFin,
            'service' => $this->service, 'sens' => $this->sens, 'type' => $this->type, 'priorite' => $this->priorite,
            'statut' => $this->statut, 'confidentialite' => $this->confidentialite, 'personne' => $this->personne, 'dossier' => $this->dossier,
            'remis' => $this->remis, 'signe' => $this->signe,
        ], fn ($v) => $v !== ''));
    }

    // Téléchargement direct du PDF (conservé pour les anciens usages).
    public function exporterPdf()
    {
        $pdf = $this->documentPdf();

        return response()->streamDownload(fn () => print ($pdf->output()), 'rapport-'.$this->cle().'-'.now()->format('Y-m-d').'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function exporterCsv()
    {
        abort_unless($this->peutExporter(), 403);

        $entete = $this->entete();
        $jeu = $this->jeu();

        return response()->streamDownload(function () use ($entete, $jeu) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, [$entete['titre']], ';');
            fputcsv($f, [__('Période'), $entete['periode']], ';');
            fputcsv($f, [__('Service'), $entete['service']], ';');
            fputcsv($f, [__('Autres filtres'), $entete['filtres'] ?: __('Aucun')], ';');
            fputcsv($f, [__('Généré par'), $entete['par'], $entete['le']], ';');
            fputcsv($f, [], ';');
            fputcsv($f, $jeu['colonnes'], ';');
            $this->trier(clone $jeu['requete'], $jeu)->chunk(500, function ($lot) use ($f, $jeu) {
                foreach ($lot as $m) {
                    fputcsv($f, ($jeu['ligne'])($m), ';');
                }
            });
            fclose($f);
        }, 'rapport-'.$this->cle().'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        return view('frontend::rapports');
    }
}
