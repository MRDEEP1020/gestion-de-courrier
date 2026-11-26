<?php

namespace Tests\Feature\Jobs;

use App\Jobs\RefreshDashboardStatsJob;
use App\Livewire\Backend\Dashboard;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\Parametre;
use App\Models\Profil;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

// Module 10 — délai moyen de traitement pré-calculé.
class RefreshDashboardStatsJobTest extends TestCase
{
    use RefreshDatabase;

    private function courrierClotureApres(int $jours, Service $service): Courrier
    {
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-2026-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'sens' => 'entrant',
            'date_mouvement' => today()->subDays($jours),
            'objet' => 'Courrier',
            'type_document' => 'Lettre',
            'mode_reception' => 'email',
            'service_id' => $service->id,
            'statut' => 'traite',
        ]);

        CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => null, 'action' => 'validation_acceptee']);

        return $courrier;
    }

    public function test_le_job_se_dispatche_sur_la_queue(): void
    {
        Queue::fake();

        RefreshDashboardStatsJob::dispatch();

        Queue::assertPushed(RefreshDashboardStatsJob::class);
    }

    public function test_le_job_est_enregistre_sur_le_scheduler(): void
    {
        Artisan::call('schedule:list');

        $this->assertStringContainsString('statistiques-tableau-de-bord', Artisan::output());
    }

    public function test_calcule_le_delai_moyen_global_et_par_service(): void
    {
        $a = Service::factory()->create();
        $b = Service::factory()->create();
        $this->courrierClotureApres(2, $a);
        $this->courrierClotureApres(4, $a);
        $this->courrierClotureApres(9, $b);

        app()->call([new RefreshDashboardStatsJob, 'handle']);

        $stats = Cache::get(RefreshDashboardStatsJob::CLE_CACHE);
        $this->assertSame(5.0, RefreshDashboardStatsJob::delaiMoyen($stats));
        $this->assertSame(3.0, RefreshDashboardStatsJob::delaiMoyen($stats, [$a->id]));
        $this->assertNull(RefreshDashboardStatsJob::delaiMoyen($stats, [999]));
    }

    // "Group A" : ex-`const PERIODE_JOURS = 90`, désormais lue dynamiquement
    // sur Parametre.
    public function test_la_periode_du_delai_moyen_est_configurable(): void
    {
        $service = Service::factory()->create();
        // Délai de 5 jours (mouvement à J-105, clôture à J-100) — la
        // clôture elle-même (courrier_historiques.created_at, filtrée par
        // la période) tombe hors de la fenêtre par défaut (90 jours).
        $courrierHorsPeriodeParDefaut = Courrier::create([
            'numero_reference' => 'GEC-2026-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'sens' => 'entrant',
            'date_mouvement' => today()->subDays(105),
            'objet' => 'Courrier',
            'type_document' => 'Lettre',
            'mode_reception' => 'email',
            'service_id' => $service->id,
            'statut' => 'traite',
        ]);
        // Datée dès sa création : l'historique est en écriture seule
        // (EcritureSeule, 2026-10-30), une entrée existante ne se modifie plus.
        CourrierHistorique::forceCreate(['courrier_id' => $courrierHorsPeriodeParDefaut->id, 'auteur_id' => null, 'action' => 'validation_acceptee', 'created_at' => now()->subDays(100)]);

        app()->call([new RefreshDashboardStatsJob, 'handle']);
        $stats = Cache::get(RefreshDashboardStatsJob::CLE_CACHE);
        $this->assertNull(RefreshDashboardStatsJob::delaiMoyen($stats), 'exclu par la période par défaut (90 jours)');

        Parametre::actuel()->update(['dashboard_delai_moyen_periode_jours' => 120]);
        Parametre::invaliderCache();

        app()->call([new RefreshDashboardStatsJob, 'handle']);
        $stats = Cache::get(RefreshDashboardStatsJob::CLE_CACHE);
        $this->assertSame(5.0, RefreshDashboardStatsJob::delaiMoyen($stats), 'inclus une fois la période élargie à 120 jours');
    }

    public function test_le_tableau_de_bord_affiche_retards_et_delai_moyen(): void
    {
        $admin = User::factory()->create(['profil_id' => Profil::where('nom', 'Administrateur')->value('id')]);
        $service = Service::factory()->create();
        $this->courrierClotureApres(6, $service);
        Courrier::create([
            'numero_reference' => 'GEC-2026-RETARD', 'sens' => 'entrant', 'date_mouvement' => today()->subDays(30),
            'echeance' => today()->subDay(), 'objet' => 'x', 'type_document' => 'Lettre', 'mode_reception' => 'email',
            'service_id' => $service->id, 'statut' => 'affecte',
        ]);
        app()->call([new RefreshDashboardStatsJob, 'handle']);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('En retard'))
            ->assertSee(__('Délai moyen de traitement'))
            ->assertSee('6 jours');
    }

    // Un collaborateur n'a pas de périmètre de service à moyenner.
    public function test_la_carte_delai_moyen_est_masquee_pour_un_collaborateur(): void
    {
        $collaborateur = User::factory()->create(['profil_id' => Profil::where('nom', 'Collaborateur')->value('id')]);

        $this->actingAs($collaborateur)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(__('Délai moyen de traitement'));
    }

    // (inventaire des statistiques) — mêmes clôtures que la page
    // « Statistiques » : une clôture par signature DG ou par la trésorerie
    // compte aussi, et un courrier validé PUIS signé n'est compté qu'une fois
    // (à sa première clôture).
    public function test_le_delai_moyen_compte_les_clotures_dg_et_tresorerie_une_seule_fois_par_courrier(): void
    {
        $service = Service::factory()->create();
        $this->courrierClotureApres(2, $service);

        // Validé (délai 10 j) puis signé par la DG : deux actions de clôture, un seul courrier.
        $valideEtSigne = $this->courrierClotureApres(10, $service);
        CourrierHistorique::forceCreate(['courrier_id' => $valideEtSigne->id, 'auteur_id' => null, 'action' => 'signe_dg_cloture', 'created_at' => now()]);

        // Clôturé par la trésorerie seule (délai 6 j).
        $tresorerie = Courrier::create([
            'numero_reference' => 'GEC-2026-TRESO', 'sens' => 'entrant', 'date_mouvement' => today()->subDays(6),
            'objet' => 'x', 'type_document' => 'Lettre', 'mode_reception' => 'email',
            'service_id' => $service->id, 'statut' => 'traite',
        ]);
        CourrierHistorique::forceCreate(['courrier_id' => $tresorerie->id, 'auteur_id' => null, 'action' => 'traite_tresorerie', 'created_at' => now()]);

        app()->call([new RefreshDashboardStatsJob, 'handle']);

        $stats = Cache::get(RefreshDashboardStatsJob::CLE_CACHE);

        // (2 + 10 + 6) / 3 = 6.0 ; sans le dédoublonnage : (2 + 10 + 10 + 6) / 4 = 7.0.
        $this->assertSame(3, array_sum(array_column($stats['par_service_jour'][$service->id], 'nombre')));
        $this->assertSame(6.0, RefreshDashboardStatsJob::delaiMoyen($stats));
    }

    public function test_la_carte_delai_moyen_affiche_la_periode_configuree(): void
    {
        $admin = User::factory()->create(['profil_id' => Profil::where('nom', 'Administrateur')->value('id')]);
        $service = Service::factory()->create();
        $this->courrierClotureApres(3, $service);
        Parametre::actuel()->update(['dashboard_delai_moyen_periode_jours' => 45]);
        Parametre::invaliderCache();
        app()->call([new RefreshDashboardStatsJob, 'handle']);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('courriers clôturés, 45 derniers jours')
            ->assertDontSee('90 derniers jours');
    }

    // (réunion : période du délai moyen variable) — n'importe quelle
    // fenêtre de dates se calcule sur le détail jour par jour.
    public function test_le_delai_moyen_se_calcule_sur_une_fenetre_de_dates(): void
    {
        $service = Service::factory()->create();
        $this->courrierClotureApres(2, $service);  // clôturé aujourd'hui, délai 2 j
        $this->courrierClotureApres(10, $service); // clôturé aujourd'hui, délai 10 j

        app()->call([new RefreshDashboardStatsJob, 'handle']);
        $stats = Cache::get(RefreshDashboardStatsJob::CLE_CACHE);

        $this->assertSame(6.0, RefreshDashboardStatsJob::delaiMoyen($stats, null, today()->subDays(7), today()));
        $this->assertSame(6.0, RefreshDashboardStatsJob::delaiMoyen($stats, [$service->id], today(), today()));
        $this->assertNull(RefreshDashboardStatsJob::delaiMoyen($stats, null, today()->subDays(30), today()->subDays(10)), 'rien de clôturé avant aujourd\'hui');
        $this->assertNull(RefreshDashboardStatsJob::delaiMoyen($stats, [999], today()->subDays(7), today()));
    }

    public function test_la_carte_permet_de_choisir_la_periode_du_delai_moyen(): void
    {
        $admin = User::factory()->create(['profil_id' => Profil::where('nom', 'Administrateur')->value('id')]);
        $service = Service::factory()->create();
        $this->courrierClotureApres(4, $service);
        app()->call([new RefreshDashboardStatsJob, 'handle']);
        $this->actingAs($admin);

        $test = Livewire::test(Dashboard::class);
        $this->assertSame(4.0, $test->get('delaiMoyen')['jours']);

        $test->call('choisirDelaiPeriode', 'semaine');
        $this->assertSame('courriers clôturés, 7 derniers jours', $test->get('delaiMoyen')['libelle']);
        $this->assertSame(4.0, $test->get('delaiMoyen')['jours']);

        // Personnalisée : une fenêtre qui exclut la clôture d'aujourd'hui.
        $test->call('choisirDelaiPeriode', 'personnalise')
            ->set('delaiDebut', today()->subDays(20)->toDateString())
            ->set('delaiFin', today()->subDays(10)->toDateString());
        $this->assertNull($test->get('delaiMoyen')['jours']);
        $this->assertStringContainsString(today()->subDays(10)->format('d/m/Y'), $test->get('delaiMoyen')['libelle']);

        // Dates invalides : retour à la période par défaut, sans erreur.
        $test->set('delaiDebut', '2026-02-31')->set('delaiFin', 'pas une date');
        $this->assertSame(4.0, $test->get('delaiMoyen')['jours']);

        // Valeur inconnue : période par défaut.
        $test->call('choisirDelaiPeriode', 'inconnue');
        $this->assertSame('', $test->get('delaiPeriode'));
    }
}
