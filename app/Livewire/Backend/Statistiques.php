<?php

namespace App\Livewire\Backend;

use App\Models\Courrier;
use App\Models\Service;
use App\Models\TransfertService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

// Page d'analyse du circuit des courriers, limitée à ce que l'utilisateur peut voir.
#[Title('Analyse et rapport')]
class Statistiques extends Component
{
    public const PERIODES = ['30_jours' => 30, '3_mois' => 90, '6_mois' => 180, '12_mois' => 365, 'tout' => 0];

    public const ETAPES = [
        'recu' => ['À orienter (reçus)', ['enregistre']],
        'transfert' => ['En transfert', ['en_attente_de_transfert', 'en_cours_de_transfert']],
        'affecte' => ['Affectés', ['affecte']],
        'traitement' => ['En traitement', ['en_traitement', 'en_attente_information']],
        'circuit' => ['Validation / signature', ['en_validation', 'en_attente_signature_dg', 'en_attente_tresorerie']],
        'traite' => ['Traités', ['traite']],
        'archive' => ['Archivés', ['archive']],
        'rejete' => ['Rejetés', ['rejete']],
    ];

    // Graphiques de comparaison affichés ensemble sur la période choisie, seulement pour les valeurs qui ont des données.
    public const GRAPHIQUES = [
        ['delai', 'service', 'barres', 'Délai moyen de traitement par service'],
        ['retard', 'service', 'barres', 'Courriers en retard par service'],
        ['recus', 'service', 'anneau', 'Courriers reçus par service'],
        ['sortants', 'service', 'anneau', 'Courriers sortants par service'],
        ['recus', 'type', 'anneau', 'Courriers reçus par type de document'],
        ['traites', 'service', 'barres', 'Courriers traités par service'],
        ['archives', 'service', 'anneau', 'Courriers archivés par service'],
        ['semaine', 'service', 'barres', 'Terminés cette semaine, par service'],
        ['attente', 'service', 'barres', 'Courriers en attente par service'],
    ];

    private const STATUTS_ATTENTE = ['en_attente_de_transfert', 'en_cours_de_transfert', 'en_attente_information'];

    #[Url]
    public string $periode = '12_mois';

    #[Url]
    public string $service = '';

    // Filtres qui s'appliquent aux chiffres de la page et aux exports.
    #[Url]
    public string $dateDebut = '';

    #[Url]
    public string $dateFin = '';

    #[Url]
    public string $sens = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $mode = '';

    #[Url]
    public string $priorite = '';

    #[Url]
    public string $etape = '';

    // Reprend les filtres de « Tous les courriers ».
    #[Url]
    public string $statut = '';

    #[Url]
    public string $confidentialite = '';

    public function mount(): void
    {
        $this->authorize('voirStatistiques', Courrier::class);
    }

    private function date(string $valeur): ?\Illuminate\Support\Carbon
    {
        try {
            return $valeur === '' ? null : \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $valeur)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Périodes « calendaires » : aujourd'hui, cette semaine, ce mois, cette année. */
    private function debutCalendaire(): ?\Carbon\CarbonInterface
    {
        return match ($this->periode) {
            'jour' => now()->startOfDay(),
            'semaine' => now()->startOfWeek(),
            'mois' => now()->startOfMonth(),
            'annee' => now()->startOfYear(),
            default => null,
        };
    }

    private function base()
    {
        $q = Courrier::query()->visiblePar(Auth::user());

        if ($this->periode === 'perso') {
            ($debut = $this->date($this->dateDebut)) && $q->where('courriers.created_at', '>=', $debut);
            ($fin = $this->date($this->dateFin)) && $q->where('courriers.created_at', '<', $fin->addDay());
        } elseif (($debut = $this->debutCalendaire()) !== null) {
            $q->where('courriers.created_at', '>=', $debut);
        } elseif (($jours = self::PERIODES[$this->periode] ?? 365) > 0) {
            $q->where('courriers.created_at', '>=', now()->subDays($jours)->startOfDay());
        }

        if ($this->service !== '') {
            $q->where('courriers.service_id', (int) $this->service);
        }

        $q->when(in_array($this->sens, ['entrant', 'sortant'], true), fn ($r) => $r->where('courriers.sens', $this->sens))
            ->when($this->type !== '', fn ($r) => $r->where('courriers.type_document', $this->type))
            ->when(in_array($this->mode, ['depot_physique', 'email', 'poste', 'fax'], true), fn ($r) => $r->where('courriers.mode_reception', $this->mode))
            ->when(in_array($this->priorite, ['basse', 'normale', 'haute', 'urgente'], true), fn ($r) => $r->where('courriers.priorite', $this->priorite))
            ->when(isset(self::ETAPES[$this->etape]), fn ($r) => $r->whereIn('courriers.statut', self::ETAPES[$this->etape][1]))
            ->when(isset(Courrier::LIBELLES_STATUT[$this->statut]), fn ($r) => $r->where('courriers.statut', $this->statut))
            ->when(ctype_digit($this->confidentialite) && (int) $this->confidentialite >= 1 && (int) $this->confidentialite <= \App\Models\User::niveauConfidentialiteMax(),
                fn ($r) => $r->where('courriers.confidentialite', (int) $this->confidentialite))
            ;

        return $q;
    }

    /** Nombre de filtres actifs en plus de la période (affiché sur la carte). */
    #[Computed]
    public function filtresActifs(): int
    {
        return count(array_filter([$this->service, $this->sens, $this->type, $this->mode, $this->priorite, $this->etape, $this->statut, $this->confidentialite], fn ($v) => $v !== ''))
            + ($this->periode !== '12_mois' ? 1 : 0);
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset(['periode', 'service', 'dateDebut', 'dateFin', 'sens', 'type', 'mode', 'priorite', 'etape', 'statut', 'confidentialite']);
    }

    /** Types de document présents dans le périmètre (pour la liste déroulante). */
    #[Computed]
    public function typesDisponibles(): array
    {
        return Courrier::query()->visiblePar(Auth::user())->whereNotNull('type_document')
            ->distinct()->orderBy('type_document')->pluck('type_document')->all();
    }

    #[Computed]
    public function services()
    {
        return Service::orderBy('nom')->get(['id', 'nom']);
    }

    #[Computed]
    public function total(): int
    {
        return $this->base()->count();
    }

    /** 1. Enregistrements par mois et par sens. */
    #[Computed]
    public function parMois(): array
    {
        $mois = [];
        foreach ($this->base()->orderBy('courriers.created_at')->get(['courriers.created_at', 'courriers.sens']) as $c) {
            $cle = $c->created_at->format('Y-m');
            $mois[$cle] ??= ['entrant' => 0, 'sortant' => 0];
            $mois[$cle][$c->sens]++;
        }

        return $mois;
    }

    #[Computed]
    public function parMode(): array
    {
        return $this->base()->selectRaw('mode_reception libelle, count(*) n')
            ->groupBy('mode_reception')->orderByDesc('n')->pluck('n', 'libelle')->all();
    }

    #[Computed]
    public function parType(): array
    {
        return $this->base()->selectRaw('type_document libelle, count(*) n')
            ->groupBy('type_document')->orderByDesc('n')->limit(8)->pluck('n', 'libelle')->all();
    }

    /** 1. Numérisation et OCR : ce que la machine a lu. */
    #[Computed]
    public function numerisation(): array
    {
        $ocr = $this->base()->selectRaw('ocr_statut s, count(*) n')->groupBy('ocr_statut')->pluck('n', 's');
        $lus = (int) ($ocr['reussi'] ?? 0);
        $echecs = (int) ($ocr['echec'] ?? 0) + (int) ($ocr['echec_qualite'] ?? 0);

        return [
            'lus' => $lus,
            'echecs' => $echecs,
            'attente' => (int) ($ocr['non_traite'] ?? 0) + (int) ($ocr['en_cours'] ?? 0),
            'confiance' => (int) round((float) $this->base()->where('ocr_statut', 'reussi')->avg('ocr_confiance')),
            'confidentiels' => $this->base()->where('confidentiel_direct', true)->count(),
        ];
    }

    /** 2. Transfert vers un service : acceptation, refus, attente, remise de l'original. */
    #[Computed]
    public function transferts(): array
    {
        $liste = TransfertService::whereIn('courrier_id', $this->base()->select('courriers.id'))
            ->get(['statut', 'created_at', 'decide_le', 'original_remis_le', 'motif_refus']);

        $decides = $liste->whereNotNull('decide_le');
        $heures = $decides->avg(fn ($t) => $t->created_at->diffInMinutes($t->decide_le, true) / 60);
        $acceptes = $liste->where('statut', 'accepte');

        return [
            'total' => $liste->count(),
            'attente' => $liste->where('statut', 'en_attente')->count(),
            'acceptes' => $acceptes->count(),
            'refuses' => $liste->where('statut', 'refuse')->count(),
            'delaiHeures' => $decides->isEmpty() ? null : round($heures, 1),
            'originauxRemis' => $acceptes->whereNotNull('original_remis_le')->count(),
        ];
    }

    /** 3. Où sont les courriers aujourd'hui. */
    #[Computed]
    public function etapes(): array
    {
        $parStatut = $this->base()->selectRaw('statut, count(*) n')->groupBy('statut')->pluck('n', 'statut');

        return collect(self::ETAPES)->map(fn ($e) => [
            'libelle' => $e[0],
            'n' => (int) collect($e[1])->sum(fn ($s) => $parStatut[$s] ?? 0),
        ])->all();
    }

    #[Computed]
    public function prioritesOuvertes(): array
    {
        return $this->base()->whereNotIn('statut', ['traite', 'archive', 'rejete'])
            ->selectRaw('priorite libelle, count(*) n')->groupBy('priorite')->pluck('n', 'libelle')->all();
    }

    #[Computed]
    public function parService(): array
    {
        return $this->base()->leftJoin('services', 'services.id', '=', 'courriers.service_id')
            ->selectRaw("coalesce(services.nom, 'Sans service (accueil)') libelle, count(*) n")
            ->groupBy('libelle')->orderByDesc('n')->limit(8)->pluck('n', 'libelle')->all();
    }

    // Associe chaque action du journal à l'étape où elle place le courrier, les autres actions étant ignorées.
    private const ACTION_ETAPE = [
        'creation' => 'recu',
        'transfert' => 'transfert', 'transmission' => 'transfert',
        'transfert_accepte' => 'affecter', 'service_valide_dga' => 'affecter',
        'affectation' => 'demarrer', 'reaffectation' => 'demarrer',
        'traitement_demarre' => 'traitement', 'reprise' => 'traitement', 'validation_refusee' => 'traitement',
        'mise_en_attente' => 'attente',
        'soumis_validation' => 'validation',
        'validation_acceptee' => null, 'rejet' => null, 'archivage_automatique' => null, 'confidentiel_remis' => null,
    ];

    private const LIBELLES_ETAPE = [
        'recu' => 'Avant orientation', 'transfert' => 'Attente d\'acceptation par le service', 'affecter' => 'Avant affectation',
        'demarrer' => 'Avant démarrage du traitement', 'traitement' => 'En traitement', 'attente' => 'En attente d\'information',
        'validation' => 'En validation',
    ];

    /**
     * Calcule le temps moyen passé dans chaque étape, d'après le journal.
     *
     * @return array<string, array{libelle: string, heures: float, n: int}>
     */
    #[Computed]
    public function dureesParEtape(): array
    {
        $somme = [];
        $nombre = [];
        $cours = [];
        $courrier = null;

        $cloturer = function (?array $enCours, $fin) use (&$somme, &$nombre) {
            if ($enCours) {
                $somme[$enCours[0]] = ($somme[$enCours[0]] ?? 0) + $enCours[1]->diffInMinutes($fin, true) / 60;
                $nombre[$enCours[0]] = ($nombre[$enCours[0]] ?? 0) + 1;
            }
        };

        $lignes = \App\Models\CourrierHistorique::whereIn('courrier_id', $this->base()->select('courriers.id'))
            ->whereIn('action', array_keys(self::ACTION_ETAPE))
            ->orderBy('courrier_id')->orderBy('created_at')->orderBy('id')
            ->cursor();

        foreach ($lignes as $h) {
            if ($h->courrier_id !== $courrier) {
                $courrier = $h->courrier_id;
                $cours = null;
            }

            $etape = self::ACTION_ETAPE[$h->action];

            if ($cours && $etape === $cours[0]) {
                continue;
            }

            $cloturer($cours, $h->created_at);
            $cours = $etape === null ? null : [$etape, $h->created_at];
        }

        $resultat = [];
        foreach (self::LIBELLES_ETAPE as $cle => $libelle) {
            if (isset($nombre[$cle])) {
                $resultat[$cle] = ['libelle' => $libelle, 'heures' => round($somme[$cle] / $nombre[$cle], 1), 'n' => $nombre[$cle]];
            }
        }

        return $resultat;
    }

    /** Courriers encore en cours, selon leur âge depuis l'enregistrement. */
    #[Computed]
    public function ancienneteOuverts(): array
    {
        $tranches = [__('0 à 7 jours') => 0, __('8 à 30 jours') => 0, __('31 à 90 jours') => 0, __('Plus de 90 jours') => 0];

        foreach ($this->base()->whereNotIn('statut', ['traite', 'archive', 'rejete'])->pluck('courriers.created_at') as $date) {
            $age = $date->diffInDays(now(), true);
            $tranches[match (true) {
                $age <= 7 => __('0 à 7 jours'),
                $age <= 30 => __('8 à 30 jours'),
                $age <= 90 => __('31 à 90 jours'),
                default => __('Plus de 90 jours'),
            }]++;
        }

        return $tranches;
    }

    /** Qui porte quoi : courriers en cours par collaborateur (dernière affectation) et dont l'échéance est dépassée. */
    #[Computed]
    public function chargeParCollaborateur(): array
    {
        $enRetard = array_flip($this->base()->enRetard()->pluck('courriers.id')->all());

        $courant = [];
        foreach (\App\Models\Affectation::whereIn('courrier_id', $this->base()->whereNotIn('statut', ['traite', 'archive', 'rejete'])->select('courriers.id'))
            ->orderBy('created_at')->orderBy('id')->get(['courrier_id', 'user_id']) as $a) {
            $courant[$a->courrier_id] = $a->user_id;
        }

        $parUser = [];
        foreach ($courant as $courrierId => $userId) {
            $parUser[$userId]['ouverts'] = ($parUser[$userId]['ouverts'] ?? 0) + 1;
            $parUser[$userId]['retard'] = ($parUser[$userId]['retard'] ?? 0) + (isset($enRetard[$courrierId]) ? 1 : 0);
        }

        $noms = \App\Models\User::whereIn('id', array_keys($parUser))->pluck('name', 'id');

        return collect($parUser)
            ->map(fn ($v, $id) => ['nom' => $noms[$id] ?? '—', 'ouverts' => $v['ouverts'], 'retard' => $v['retard']])
            ->sortByDesc('ouverts')->take(8)->values()->all();
    }

    /** 4. SLA : échéances tenues, en retard, à venir. */
    #[Computed]
    public function delais(): array
    {
        $clos = $this->base()->whereNotNull('chrono_debut_le')->whereNotNull('chrono_fin_le')
            ->get(['chrono_debut_le', 'chrono_fin_le', 'date_limite']);

        $n = $clos->count();
        $hors = $clos->filter(fn ($c) => $c->date_limite && $c->chrono_fin_le->toDateString() > $c->date_limite->toDateString())->count();
        $heures = $clos->avg(fn ($c) => $c->chrono_debut_le->diffInMinutes($c->chrono_fin_le, true) / 60);

        $ouverts = fn () => $this->base()->whereNotIn('statut', ['traite', 'archive', 'rejete'])->whereNotNull('date_limite');

        return [
            'clos' => $n,
            'jours' => $n > 0 ? round($heures / 24, 1) : null,
            'tauxRespect' => $n > 0 ? (int) round(100 * ($n - $hors) / $n) : null,
            'enRetard' => $this->base()->enRetard()->count(),
            'cetteSemaine' => $ouverts()->whereBetween('date_limite', [now()->toDateString(), now()->addDays(7)->toDateString()])->count(),
        ];
    }

    private function ouverts()
    {
        return $this->base()->whereNotIn('courriers.statut', ['traite', 'archive', 'rejete']);
    }

    /** Les 9 chiffres clés de la note : total, reçus, sortants, en retard, en attente, délai, terminés cette semaine, urgents, archivés. */
    #[Computed]
    public function chiffres(): array
    {
        return [
            'total' => $this->total,
            'recus' => $this->base()->where('courriers.sens', 'entrant')->count(),
            'sortants' => $this->base()->where('courriers.sens', 'sortant')->count(),
            'retard' => $this->base()->enRetard()->count(),
            'attente' => $this->base()->whereIn('courriers.statut', self::STATUTS_ATTENTE)->count(),
            'terminesSemaine' => $this->base()->whereBetween('courriers.chrono_fin_le', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'urgents' => $this->ouverts()->where('courriers.priorite', 'urgente')->count(),
            'archives' => $this->base()->where('courriers.statut', 'archive')->count(),
        ];
    }

    /**
     * Regroupe une mesure par service ou par type de document, de la plus grande valeur à la plus petite.
     *
     * @return array<string, float|int>
     */
    public function donneesGraphique(string $mesure, string $regroupement): array
    {
        $parType = $regroupement === 'type';
        // Le libellé de repli est traduit, puis échappé par le pilote de la base.
        $repli = \Illuminate\Support\Facades\DB::getPdo()->quote($parType ? __('Non précisé') : __('Sans service (accueil)'));
        $colonne = $parType ? "coalesce(courriers.type_document, {$repli})" : "coalesce(services.nom, {$repli})";

        $q = $this->base();
        if (! $parType) {
            $q->leftJoin('services', 'services.id', '=', 'courriers.service_id');
        }

        if ($mesure === 'delai') {
            $lignes = $q->whereNotNull('courriers.chrono_debut_le')->whereNotNull('courriers.chrono_fin_le')
                ->selectRaw($colonne.' as libelle, courriers.chrono_debut_le as debut, courriers.chrono_fin_le as fin')->get();

            return $lignes->groupBy('libelle')->map(fn ($g) => round($g->avg(
                fn ($c) => \Illuminate\Support\Carbon::parse($c->debut)->diffInMinutes(\Illuminate\Support\Carbon::parse($c->fin), true) / 1440
            ), 1))->sortDesc()->all();
        }

        match ($mesure) {
            'retard' => $q->enRetard(),
            'recus' => $q->where('courriers.sens', 'entrant'),
            'sortants' => $q->where('courriers.sens', 'sortant'),
            'attente' => $q->whereIn('courriers.statut', self::STATUTS_ATTENTE),
            'traites' => $q->where('courriers.statut', 'traite'),
            'archives' => $q->where('courriers.statut', 'archive'),
            'urgents' => $q->whereNotIn('courriers.statut', ['traite', 'archive', 'rejete'])->where('courriers.priorite', 'urgente'),
            'semaine' => $q->whereBetween('courriers.chrono_fin_le', [now()->startOfWeek(), now()->endOfWeek()]),
        };

        return $q->selectRaw($colonne.' as libelle, count(*) as n')->groupBy('libelle')->orderByDesc('n')->orderBy('libelle')
            ->pluck('n', 'libelle')->map(fn ($n) => (int) $n)->all();
    }

    /** Les graphiques de la note qui ont des données : [titre, forme, unité, données]. */
    #[Computed]
    public function graphiques(): array
    {
        $liste = [];
        foreach (self::GRAPHIQUES as [$mesure, $regroupement, $forme, $titre]) {
            $donnees = $this->donneesGraphique($mesure, $regroupement);
            if ($donnees !== []) {
                $liste[] = ['titre' => $titre, 'forme' => $forme, 'unite' => $mesure === 'delai' ? 'j' : '', 'donnees' => $donnees];
            }
        }

        return $liste;
    }

    /** 4. Délai réel contre cible (sla_jours du courrier), par type de document. */
    #[Computed]
    public function delaisParType(): array
    {
        return $this->base()->whereNotNull('chrono_debut_le')->whereNotNull('chrono_fin_le')
            ->get(['type_document', 'sla_jours', 'chrono_debut_le', 'chrono_fin_le'])
            ->groupBy('type_document')
            ->map(fn ($g) => [
                'reel' => round($g->avg(fn ($c) => $c->chrono_debut_le->diffInMinutes($c->chrono_fin_le, true) / 1440), 1),
                'cible' => $g->whereNotNull('sla_jours')->isEmpty() ? null : (float) round($g->avg('sla_jours'), 1),
                'n' => $g->count(),
            ])->sortByDesc('n')->take(6)->all();
    }

    /** 5. Classement (proposition automatique) et conservation légale. */
    #[Computed]
    public function classement(): array
    {
        $statuts = $this->base()->selectRaw('classement_statut s, count(*) n')->groupBy('classement_statut')->pluck('n', 's');

        return [
            'classes' => (int) ($statuts['valide'] ?? 0),
            'proposes' => (int) ($statuts['propose'] ?? 0),
            'nonClasses' => (int) ($statuts['non_classe'] ?? 0),
            'enDossier' => $this->base()->whereNotNull('dossier_classement_id')->count(),
        ];
    }

    #[Computed]
    public function conservation(): array
    {
        $archives = fn () => $this->base()->where('statut', 'archive');

        return [
            'archives' => $archives()->count(),
            'expirentBientot' => $archives()->whereBetween('conserver_jusqua', [now()->toDateString(), now()->addDays(90)->toDateString()])->count(),
            'gelJuridique' => $this->base()->where('gel_juridique', true)->count(),
        ];
    }

    /** Exporte les mêmes chiffres que la page, en CSV ou en PDF, pour qui a le privilège des rapports. */
    public function peutExporter(): bool
    {
        return (bool) Auth::user()?->hasPrivilege('statistiques.rapports');
    }

    /** @return array<int, array{titre: string, colonnes: array<int, string>, lignes: array<int, array<int, string|int|float|null>>}> */
    public function donneesRapport(): array
    {
        $d = $this->delais;
        $n = $this->numerisation;
        $t = $this->transferts;
        $c = $this->classement;
        $k = $this->conservation;
        $cartes = [__('Indicateur'), __('Valeur')];
        $paires = fn (array $a) => collect($a)->map(fn ($v, $cle) => [str_replace('_', ' ', ucfirst((string) $cle)), $v])->values()->all();

        return [
            ['titre' => __('Synthèse'), 'colonnes' => $cartes, 'lignes' => [
                [__('Courriers dans le périmètre'), $this->total],
                [__('À orienter (reçus)'), $this->etapes['recu']['n']],
                [__('Transferts en attente'), $t['attente']],
                [__('Courriers en retard'), $d['enRetard']],
                [__('Échéances cette semaine'), $d['cetteSemaine']],
            ]],
            ['titre' => __('Enregistrements par mois'), 'colonnes' => [__('Mois'), __('Entrants'), __('Sortants')],
                'lignes' => collect($this->parMois)->map(fn ($v, $m) => [$m, $v['entrant'], $v['sortant']])->values()->all()],
            ['titre' => __('Mode de réception'), 'colonnes' => [__('Mode'), __('Courriers')], 'lignes' => $paires($this->parMode)],
            ['titre' => __('Types de document'), 'colonnes' => [__('Type'), __('Courriers')], 'lignes' => $paires($this->parType)],
            ['titre' => __('OCR'), 'colonnes' => $cartes, 'lignes' => [
                [__('Lus'), $n['lus']], [__('Confiance moyenne (%)'), $n['confiance']], [__('En attente'), $n['attente']],
                [__('Échecs'), $n['echecs']], [__('Confidentiels'), $n['confidentiels']],
            ]],
            ['titre' => __('Transfert à un service'), 'colonnes' => $cartes, 'lignes' => [
                [__('Transferts'), $t['total']], [__('Acceptés'), $t['acceptes']], [__('En attente'), $t['attente']],
                [__('Refusés'), $t['refuses']], [__('Délai moyen de décision (h)'), $t['delaiHeures']],
                [__('Originaux remis'), $t['originauxRemis']],
            ]],
            ['titre' => __('Affectation et traitement'), 'colonnes' => [__('Étape'), __('Courriers')],
                'lignes' => collect($this->etapes)->map(fn ($e) => [__($e['libelle']), $e['n']])->values()->all()],
            ['titre' => __('En cours, par priorité'), 'colonnes' => [__('Priorité'), __('Courriers')], 'lignes' => $paires($this->prioritesOuvertes)],
            ['titre' => __('Courriers par service'), 'colonnes' => [__('Service'), __('Courriers')], 'lignes' => $paires($this->parService)],
            ['titre' => __('Temps moyen passé à chaque étape'), 'colonnes' => [__('Étape'), __('Passages'), __('Durée moyenne (heures)')],
                'lignes' => collect($this->dureesParEtape)->map(fn ($e) => [__($e['libelle']), $e['n'], $e['heures']])->values()->all()],
            ['titre' => __('Ancienneté des courriers en cours'), 'colonnes' => [__('Âge'), __('Courriers')],
                'lignes' => collect($this->ancienneteOuverts)->map(fn ($nb, $tranche) => [__($tranche), $nb])->values()->all()],
            ['titre' => __('Charge par collaborateur'), 'colonnes' => [__('Collaborateur'), __('En cours'), __('Dont en retard')],
                'lignes' => collect($this->chargeParCollaborateur)->map(fn ($x) => [$x['nom'], $x['ouverts'], $x['retard']])->all()],
            ['titre' => __('Délais (SLA)'), 'colonnes' => $cartes, 'lignes' => [
                [__('Courriers clôturés'), $d['clos']], [__('Délai moyen (jours)'), $d['jours']], [__('Dans les délais (%)'), $d['tauxRespect']],
            ]],
            ...collect($this->graphiques)->map(fn ($g) => [
                'graphique' => true, // Dessiné en barres dans le PDF, en tableau dans le CSV.
                'unite' => $g['unite'],
                'forme' => $g['forme'],
                'titre' => __($g['titre']),
                'colonnes' => [__('Libellé'), $g['unite'] === 'j' ? __('Jours') : __('Courriers')],
                'lignes' => collect($g['donnees'])->map(fn ($v, $l) => [$l, $v])->values()->all(),
            ])->all(),
            ['titre' => __('Délai réel contre cible'), 'colonnes' => [__('Type'), __('Clôturés'), __('Réel (jours)'), __('Cible (jours)')],
                'lignes' => collect($this->delaisParType)->map(fn ($x, $type) => [$type, $x['n'], $x['reel'], $x['cible']])->values()->all()],
            ['titre' => __('Classement et conservation'), 'colonnes' => $cartes, 'lignes' => [
                [__('Classés'), $c['classes']], [__('Proposition à valider'), $c['proposes']], [__('Pas encore analysés'), $c['nonClasses']],
                [__('Rangés dans un dossier'), $c['enDossier']], [__('Archivés'), $k['archives']],
                [__('Conservation expirant sous 90 jours'), $k['expirentBientot']], [__('Sous gel juridique'), $k['gelJuridique']],
            ]],
        ];
    }

    private function enteteRapport(): array
    {
        $service = $this->service !== '' ? ($this->services->firstWhere('id', (int) $this->service)?->nom ?? '') : __('Tous les services');

        return [
            'periode' => __([
                '30_jours' => '30 derniers jours', '3_mois' => '3 derniers mois', '6_mois' => '6 derniers mois',
                '12_mois' => '12 derniers mois', 'tout' => 'Toute la période',
                'jour' => 'Aujourd\'hui', 'semaine' => 'Cette semaine', 'mois' => 'Ce mois-ci', 'annee' => 'Cette année',
            ][$this->periode] ?? '12 derniers mois'),
            'service' => $service,
            'filtres' => collect([
                $this->sens ? __('Sens').' : '.$this->sens : null,
                $this->type ? __('Type').' : '.$this->type : null,
                $this->mode ? __('Mode').' : '.str_replace('_', ' ', $this->mode) : null,
                $this->priorite ? __('Priorité').' : '.$this->priorite : null,
                isset(self::ETAPES[$this->etape]) ? __('Étape').' : '.__(self::ETAPES[$this->etape][0]) : null,
                isset(Courrier::LIBELLES_STATUT[$this->statut]) ? __('Statut').' : '.Courrier::libelleStatut($this->statut) : null,
                $this->confidentialite !== '' ? __('Confidentialité').' : '.$this->confidentialite : null,
            ])->filter()->implode(' · '),
            'par' => Auth::user()->name,
            'le' => now()->format('d/m/Y H:i'),
        ];
    }

    public function exporterCsv()
    {
        abort_unless($this->peutExporter(), 403);

        $entete = $this->enteteRapport();
        $nom = 'analyse-rapport-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($entete) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, [__('Analyse et rapport GEC')], ';');
            fputcsv($f, [__('Période'), $entete['periode']], ';');
            fputcsv($f, [__('Service'), $entete['service']], ';');
            fputcsv($f, [__('Autres filtres'), $entete['filtres'] ?: __('Aucun')], ';');
            fputcsv($f, [__('Généré par'), $entete['par'], $entete['le']], ';');

            foreach ($this->donneesRapport() as $section) {
                fputcsv($f, [], ';');
                fputcsv($f, [$section['titre']], ';');
                fputcsv($f, $section['colonnes'], ';');
                foreach ($section['lignes'] as $ligne) {
                    fputcsv($f, $ligne, ';');
                }
            }
            fclose($f);
        }, $nom, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exporterPdf()
    {
        abort_unless($this->peutExporter(), 403);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.analyse-rapport', [
            'entete' => $this->enteteRapport(),
            'sections' => $this->donneesRapport(),
            'chiffres' => $this->chiffres,
            'delai' => $this->delais,
        ])->setPaper('a4');

        return response()->streamDownload(fn () => print ($pdf->output()), 'analyse-rapport-'.now()->format('Y-m-d').'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function render()
    {
        return view('frontend::statistiques');
    }
}
