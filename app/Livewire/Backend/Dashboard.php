<?php

namespace App\Livewire\Backend;

use App\Jobs\RefreshDashboardStatsJob;
use App\Models\Courrier;
use App\Models\Parametre;
use App\Services\WorkflowService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

// Affiche le tableau de bord, dont les cartes et le tableau sont filtrés selon les privilèges de l'utilisateur.
#[Title('Tableau de bord')]
class Dashboard extends Component
{
    // Périodes rapides du délai moyen, en jours.
    public const DELAI_PRESETS = ['semaine' => 7, '2_semaines' => 14, 'mois' => 30];

    // Période choisie pour le délai moyen : par défaut, un préréglage ou une plage personnalisée.
    public string $delaiPeriode = '';

    public string $delaiDebut = '';

    public string $delaiFin = '';

    // Redirige vers les paramètres du compte si l'utilisateur n'a pas le privilège du tableau de bord.
    public function mount(): void
    {
        if (! Auth::user()->hasPrivilege('dashboard.voir')) {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }

    // Limite les courriers à ceux que l'utilisateur pourrait ouvrir individuellement.
    private function courriersVisibles(): Builder
    {
        return Courrier::query()->visiblePar(Auth::user());
    }

    // Chaque carte a son propre privilège et renvoie null sans lui.
    #[Computed]
    public function courrierEntrantAujourdhui(): ?array
    {
        return Auth::user()->hasPrivilege('dashboard.courrier_entrant')
            ? $this->compterAujourdhuiEtHier('entrant')
            : null;
    }

    #[Computed]
    public function courrierSortantAujourdhui(): ?array
    {
        return Auth::user()->hasPrivilege('dashboard.courrier_sortant')
            ? $this->compterAujourdhuiEtHier('sortant')
            : null;
    }

    // Calcule la différence en valeur absolue plutôt qu'en pourcentage, pour éviter une division par zéro.
    private function compterAujourdhuiEtHier(string $sens): array
    {
        $aujourdhui = $this->courriersVisibles()->where('sens', $sens)->whereDate('date_mouvement', today())->count();
        $hier = $this->courriersVisibles()->where('sens', $sens)->whereDate('date_mouvement', today()->subDay())->count();

        return ['total' => $aujourdhui, 'delta' => $aujourdhui - $hier];
    }

    #[Computed]
    public function enAttenteDeTraitement(): ?int
    {
        if (! Auth::user()->hasPrivilege('dashboard.en_attente')) {
            return null;
        }

        return $this->courriersVisibles()->whereIn('statut', WorkflowService::statutsActifs())->count();
    }

    #[Computed]
    public function courriersUrgents(): ?int
    {
        if (! Auth::user()->hasPrivilege('dashboard.urgents')) {
            return null;
        }

        return $this->courriersVisibles()
            ->whereIn('statut', WorkflowService::statutsActifs())
            ->where('priorite', 'urgente')
            ->count();
    }

    // Compte les courriers encore actifs dont la date limite est dépassée.
    #[Computed]
    public function courriersEnRetard(): ?int
    {
        if (! Auth::user()->hasPrivilege('dashboard.en_retard')) {
            return null;
        }

        return $this->courriersVisibles()->enRetard()->count();
    }

    // Courriers entrants visibles, mois par mois sur douze mois ; même privilège que la carte « Courrier entrant ».
    #[Computed]
    public function courriersParMois(): ?array
    {
        if (! Auth::user()->hasPrivilege('dashboard.courrier_entrant')) {
            return null;
        }

        $premier = today()->startOfMonth()->subMonths(11);

        // Regroupe par jour en base (même écriture en MySQL et SQLite), puis par mois ici.
        $parMois = $this->courriersVisibles()
            ->where('sens', 'entrant')
            ->where('date_mouvement', '>=', $premier)
            ->toBase()
            ->selectRaw('DATE(date_mouvement) as jour, COUNT(*) as total')
            ->groupByRaw('DATE(date_mouvement)')
            ->get()
            ->groupBy(fn ($ligne) => substr((string) $ligne->jour, 0, 7))
            ->map(fn ($lignes) => (int) $lignes->sum('total'));

        return collect(range(0, 11))->map(function (int $decalage) use ($premier, $parMois) {
            $mois = $premier->addMonths($decalage);

            return [
                'court' => ucfirst($mois->translatedFormat('M')),
                'libelle' => ucfirst($mois->translatedFormat('F Y')),
                'total' => $parMois->get($mois->format('Y-m'), 0),
            ];
        })->all();
    }

    // Part des courriers en cours encore dans les délais ; même privilège que la carte « En retard ».
    #[Computed]
    public function respectDesDelais(): ?array
    {
        if (! Auth::user()->hasPrivilege('dashboard.en_retard')) {
            return null;
        }

        $actifs = $this->courriersVisibles()->whereIn('statut', WorkflowService::statutsActifs())->count();
        $retard = min($actifs, $this->courriersEnRetard);

        return [
            'actifs' => $actifs,
            'retard' => $retard,
            // Arrondit vers le bas : « 100 % » seulement quand aucun courrier n'est en retard.
            'taux' => $actifs > 0 ? (int) floor(100 * ($actifs - $retard) / $actifs) : null,
        ];
    }

    // Compte les courriers acceptés par le service mais pas encore affectés.
    #[Computed]
    public function courriersAAffecter(): ?int
    {
        if (! Auth::user()->hasPrivilege('dashboard.non_transferes')) {
            return null;
        }

        return $this->courriersVisibles()->aAffecter()->count();
    }

    // Reprend les trois onglets de « Mes courriers » pour la réceptionniste, avec la même requête.
    #[Computed]
    public function mesCourriersATransferer(): ?int
    {
        return Auth::user()->hasPrivilege('dashboard.mes_a_transferer')
            ? $this->mesCourriersDansOnglet('en_attente_de_transfert')->count()
            : null;
    }

    #[Computed]
    public function mesCourriersEnAttenteAcceptation(): ?int
    {
        return Auth::user()->hasPrivilege('dashboard.mes_en_attente_acceptation')
            ? $this->mesCourriersDansOnglet('en_cours_de_transfert')->count()
            : null;
    }

    // Garde dans l'onglet « Acceptés » les originaux déjà remis, et compte ceux qui restent à remettre.
    #[Computed]
    public function mesCourriersAcceptes(): ?array
    {
        if (! Auth::user()->hasPrivilege('dashboard.mes_acceptes')) {
            return null;
        }

        return [
            'total' => $this->mesCourriersDansOnglet('acceptes')->count(),
            'a_remettre' => $this->mesCourriersDansOnglet('acceptes')
                ->whereHas('dernierTransfert', fn ($q) => $q->whereNull('original_remis_le'))
                ->count(),
        ];
    }

    private function mesCourriersDansOnglet(string $onglet): Builder
    {
        return Courrier::query()->enregistresPar(Auth::user())->ongletMesCourriers($onglet);
    }

    // Applique les privilèges aux cartes « Notifications » et « Calendrier » du panneau latéral.
    #[Computed]
    public function peutVoirNotifications(): bool
    {
        return Auth::user()->hasPrivilege('dashboard.notifications');
    }

    // Montre un aperçu des notifications de l'utilisateur connecté.
    #[Computed]
    public function notificationsRecentes()
    {
        if (! $this->peutVoirNotifications) {
            return null;
        }

        return Auth::user()->notifications()->latest()->take(3)->get();
    }

    // Rafraîchit la carte des notifications quand la cloche reçoit une nouvelle notification.
    #[On('notifications-mises-a-jour')]
    public function rafraichirNotifications(): void
    {
        unset($this->notificationsRecentes);
    }

    // Donne le délai moyen déjà calculé en arrière-plan, pour toute l'entreprise ou les services de l'utilisateur.
    #[Computed]
    public function delaiMoyen(): ?array
    {
        $user = Auth::user();

        if (! $user->hasPrivilege('dashboard.delai_moyen')) {
            return null;
        }

        if ($user->hasPrivilege('courriers.voir_tout')) {
            $serviceIds = null;
        } elseif ($user->hasPrivilege('courriers.voir_service') || ! empty($user->idsServicesRepresentes())) {
            // Inclut l'entité dont il remplace le chef absent.
            $serviceIds = $user->idsServicesDiriges();
        } else {
            return null;
        }

        [$debut, $fin, $libelle] = $this->fenetreDelai();

        $stats = Cache::get(RefreshDashboardStatsJob::CLE_CACHE);

        // Traite un ancien cache sans détail par jour comme un calcul pas encore fait.
        if ($stats === null || ! isset($stats['par_service_jour'])) {
            // Demande un recalcul au plus toutes les 10 minutes quand les chiffres sont absents.
            if (Cache::add(RefreshDashboardStatsJob::CLE_CACHE.'.demande', true, 600)) {
                RefreshDashboardStatsJob::dispatch();
            }

            return ['jours' => null, 'en_calcul' => true, 'libelle' => $libelle];
        }

        return ['jours' => RefreshDashboardStatsJob::delaiMoyen($stats, $serviceIds, $debut, $fin), 'en_calcul' => false, 'libelle' => $libelle];
    }

    // Détermine la période du délai moyen, avec un repli sur la période par défaut si les dates sont invalides.
    private function fenetreDelai(): array
    {
        $aujourdhui = today();

        if ($this->delaiPeriode === 'personnalise') {
            $debut = $this->dateValide($this->delaiDebut);
            $fin = $this->dateValide($this->delaiFin);

            if ($debut !== null && $fin !== null) {
                $fin = $fin->min($aujourdhui);
                $debut = $debut->max($aujourdhui->subDays(RefreshDashboardStatsJob::HISTORIQUE_JOURS));

                if ($debut->lte($fin)) {
                    return [$debut, $fin, __('courriers clôturés du :debut au :fin', ['debut' => $debut->format('d/m/Y'), 'fin' => $fin->format('d/m/Y')])];
                }
            }
        }

        $jours = self::DELAI_PRESETS[$this->delaiPeriode] ?? (int) Parametre::actuel()->dashboard_delai_moyen_periode_jours;

        return [
            $aujourdhui->subDays($jours),
            $aujourdhui,
            trans_choice('courriers clôturés, :n dernier jour|courriers clôturés, :n derniers jours', $jours, ['n' => $jours]),
        ];
    }

    private function dateValide(string $valeur): ?CarbonInterface
    {
        // Ignore les dates mal formées venues du navigateur.
        try {
            $date = Carbon::createFromFormat('!Y-m-d', $valeur);
        } catch (\Throwable) {
            return null;
        }

        return $date !== false && $date->format('Y-m-d') === $valeur ? $date : null;
    }

    // Choisit la période du délai moyen parmi les préréglages ou deux dates.
    public function choisirDelaiPeriode(string $periode): void
    {
        $this->delaiPeriode = $periode === 'personnalise' || isset(self::DELAI_PRESETS[$periode]) ? $periode : '';

        if ($this->delaiPeriode === 'personnalise' && $this->delaiDebut === '') {
            $this->delaiDebut = today()->subDays(29)->toDateString();
            $this->delaiFin = today()->toDateString();
        }

        unset($this->delaiMoyen);
    }

    public function updatedDelaiDebut(): void
    {
        unset($this->delaiMoyen);
    }

    public function updatedDelaiFin(): void
    {
        unset($this->delaiMoyen);
    }

    #[Computed]
    public function derniersCourriers()
    {
        if (! Auth::user()->hasPrivilege('dashboard.derniers_courriers')) {
            return null;
        }

        if ($this->listeMesCourriers) {
            return Courrier::query()
                ->enregistresPar(Auth::user())
                ->with(['service', 'dernierTransfert'])
                ->latest('date_mouvement')
                ->limit(8)
                ->get();
        }

        return $this->courriersVisibles()
            ->with('service')
            ->latest('date_mouvement')
            ->limit(8)
            ->get();
    }

    // Liste les courriers entrants de la réceptionniste avec leur service, leur décharge et leur original.
    #[Computed]
    public function listeMesCourriers(): bool
    {
        $user = Auth::user();

        return $user->can('voirMesCourriers', Courrier::class)
            && ! ($user->can('rechercher', Courrier::class) && $user->hasPrivilege('courriers.menu_tous_les_courriers'));
    }

    // Liste les cinq courriers en circuit dont l'utilisateur doit s'occuper, pour qui a le privilège des tâches du jour.
    #[Computed]
    public function tachesDuJour()
    {
        if (! Auth::user()->hasPrivilege('dashboard.taches_du_jour')) {
            return null;
        }

        // Trie par échéance, puis par heure du chronomètre, puis par ancienneté, avec les courriers sans date en dernier.
        return $this->courriersATraiter()
            ->with('service')
            ->orderByRaw('date_limite is null')
            ->orderBy('date_limite')
            ->orderByRaw('chrono_fin_le is null')
            ->orderBy('chrono_fin_le')
            ->oldest('date_mouvement')
            ->limit(5)
            ->get(['id', 'numero_reference', 'objet', 'statut', 'priorite', 'date_limite', 'date_mouvement', 'service_id', 'chrono_debut_le', 'chrono_fin_le', 'chrono_arrete_le']);
    }

    // Compteur de toutes les tâches du jour, même si la carte n'en montre que cinq.
    #[Computed]
    public function totalTachesDuJour(): int
    {
        if (! Auth::user()->hasPrivilege('dashboard.taches_du_jour')) {
            return 0;
        }

        return $this->courriersATraiter()->count();
    }

    private function courriersATraiter(): Builder
    {
        return Courrier::query()
            ->visiblePar(Auth::user(), false)
            ->whereIn('statut', WorkflowService::statutsActifs());
    }

    public function render()
    {
        return view('frontend::dashboard');
    }
}
