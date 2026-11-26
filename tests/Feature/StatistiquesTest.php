<?php

namespace Tests\Feature;

use App\Livewire\Backend\Statistiques;
use App\Models\Courrier;
use App\Models\Profil;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// « Analyse et rapport », refaite à zéro.
class StatistiquesTest extends TestCase
{
    use RefreshDatabase;

    private function utilisateur(string $profil): User
    {
        return User::factory()->create(['profil_id' => Profil::where('nom', $profil)->value('id')]);
    }

    public function test_un_compte_sans_le_privilege_est_refuse(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Statistiques::class)->assertForbidden();
    }

    public function test_export_csv_et_pdf_pour_un_profil_autorise(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        Courrier::create([
            'numero_reference' => 'GEC-2026-1', 'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'x',
            'type_document' => 'Lettre', 'mode_reception' => 'email',
        ]);

        Livewire::test(Statistiques::class)->call('exporterCsv')->assertFileDownloaded('analyse-rapport-'.now()->format('Y-m-d').'.csv');
        Livewire::test(Statistiques::class)->call('exporterPdf')->assertFileDownloaded('analyse-rapport-'.now()->format('Y-m-d').'.pdf');
    }

    public function test_les_filtres_restreignent_les_chiffres_et_se_reinitialisent(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        foreach ([['entrant', 'Lettre', 'urgente'], ['entrant', 'Facture', 'normale'], ['sortant', 'Lettre', 'normale']] as $k => [$sens, $type, $prio]) {
            Courrier::create([
                'numero_reference' => 'GEC-2026-F'.$k, 'sens' => $sens, 'date_mouvement' => now(), 'objet' => 'Objet '.$type.$k,
                'type_document' => $type, 'mode_reception' => 'email', 'priorite' => $prio,
            ]);
        }

        $page = Livewire::test(Statistiques::class);
        $this->assertSame(3, $page->get('total'));
        $this->assertSame(0, $page->get('filtresActifs') - 0 * 1);

        $this->assertSame(2, $page->set('sens', 'entrant')->get('total'));
        $this->assertSame(1, $page->set('type', 'Facture')->get('total'));
        $this->assertSame(1, $page->set('type', '')->set('priorite', 'urgente')->get('total'));
        $this->assertSame(3, $page->set('priorite', '')->set('sens', '')->set('statut', 'enregistre')->get('total'));
        $this->assertSame(0, $page->set('statut', 'archive')->get('total'));
        $this->assertSame(0, $page->set('statut', '')->set('confidentialite', '5')->get('total'));
        $this->assertSame(3, $page->set('confidentialite', '1')->get('total'));
        $this->assertSame(3, $page->set('statut', 'nimporte')->set('confidentialite', '')->get('total'));
        $this->assertSame(3, $page->call('reinitialiserFiltres')->get('total'));
        $this->assertSame(0, $page->get('filtresActifs'));

        $page->set('periode', 'perso')->set('dateDebut', now()->addDay()->format('Y-m-d'));
        $this->assertSame(0, $page->get('total'));
        $page->set('dateDebut', 'pas-une-date');
        $this->assertSame(3, $page->get('total'));
    }

    public function test_export_refuse_sans_le_privilege_rapports(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        \App\Models\Privilege::where('cle', 'statistiques.rapports')->firstOrFail()
            ->profils()->detach(Profil::where('nom', 'Administrateur')->value('id'));

        $page = Livewire::test(Statistiques::class);

        $this->assertFalse($page->instance()->peutExporter());
        $page->call('exporterCsv')->assertForbidden();
    }

    public function test_temps_par_etape_anciennete_et_charge_par_collaborateur(): void
    {
        $this->actingAs($admin = $this->utilisateur('Administrateur'));
        $agent = User::factory()->create(['name' => 'Agent Test']);

        $courrier = Courrier::create([
            'numero_reference' => 'GEC-2026-D1', 'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'x',
            'type_document' => 'Lettre', 'mode_reception' => 'email', 'statut' => 'affecte',
            'date_limite' => now()->subDays(2)->toDateString(),
        ]);
        $courrier->forceFill(['created_at' => now()->subDays(40), 'date_limite' => now()->subDays(2)->toDateString()])->saveQuietly();

        // creation (J-40) -> transfert (+10 h) -> accepté (+14 h) -> affecté (+24 h) : « Avant orientation » 10 h,
        // « Attente d'acceptation » 14 h, « Avant affectation » 24 h ; l'étape en cours (affecté) n'est pas comptée.
        $debut = now()->subDays(40);
        foreach ([['creation', 0], ['transfert', 10], ['transfert_accepte', 24], ['affectation', 48]] as [$action, $h]) {
            \App\Models\CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $admin->id, 'action' => $action])
                ->forceFill(['created_at' => $debut->addHours($h)])->saveQuietly();
        }
        \App\Models\Affectation::create(['courrier_id' => $courrier->id, 'user_id' => $agent->id, 'affecte_par_id' => $admin->id]);

        $page = Livewire::test(Statistiques::class)->set('periode', 'tout')
            ->assertDontSee('Temps moyen passé à chaque étape');

        $etapes = $page->get('dureesParEtape');
        $this->assertSame(10.0, $etapes['recu']['heures']);
        $this->assertSame(14.0, $etapes['transfert']['heures']);
        $this->assertSame(24.0, $etapes['affecter']['heures']);
        $this->assertArrayNotHasKey('demarrer', $etapes);

        $this->assertSame(1, $page->get('ancienneteOuverts')['31 à 90 jours']);
        $this->assertSame([['nom' => 'Agent Test', 'ouverts' => 1, 'retard' => 1]], $page->get('chargeParCollaborateur'));
    }

    public function test_la_page_se_calcule_sur_une_base_vide_et_remplie(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));

        Livewire::test(Statistiques::class)
            ->assertOk()
            ->assertSee('Analyse et rapport')
            ->assertSee('Aucun courrier sur cette période.');

        foreach (range(1, 3) as $i) {
            Courrier::create([
                'numero_reference' => 'GEC-2026-'.random_int(1, 999999),
                'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'x',
                'type_document' => 'Lettre', 'mode_reception' => 'email',
            ]);
        }

        $page = Livewire::test(Statistiques::class)
            ->assertSee('Courriers reçus')
            ->assertSee('Comparaison')
            ->assertDontSee('Classement et conservation')
            ->assertDontSee('Transfert à un service');

        $this->assertSame(3, $page->get('total'));
        $this->assertSame(3, array_sum(array_column($page->get('etapes'), 'n')));
        $this->assertSame(0, $page->get('transferts')['total']);
        $this->assertSame(3, $page->get('classement')['nonClasses']);

        $page->set('periode', '30_jours')->set('service', '')->assertOk();
    }

    // note manuscrite : 9 chiffres clés + comparaison en barres.
    public function test_les_neuf_chiffres_cles_et_les_graphiques_de_comparaison(): void
    {
        $this->actingAs($this->utilisateur('Administrateur'));
        $service = \App\Models\Service::factory()->create(['nom' => 'Service Alpha']);

        $nouveau = fn (array $a) => Courrier::create($a + [
            'numero_reference' => 'GEC-2026-'.random_int(1, 999999), 'date_mouvement' => now(), 'objet' => 'x',
            'type_document' => 'Facture', 'mode_reception' => 'email', 'sens' => 'entrant', 'service_id' => $service->id,
        ]);
        $nouveau(['statut' => 'enregistre', 'priorite' => 'urgente']);
        $nouveau(['statut' => 'en_attente_de_transfert']);
        $nouveau(['sens' => 'sortant', 'statut' => 'archive']);
        $clos = $nouveau(['statut' => 'traite']);
        $clos->forceFill(['chrono_debut_le' => now()->subDays(4), 'chrono_fin_le' => now()])->saveQuietly();

        $page = Livewire::test(Statistiques::class)->set('periode', 'tout');
        $c = $page->get('chiffres');
        $this->assertSame(4, $c['total']);
        $this->assertSame(3, $c['recus']);
        $this->assertSame(1, $c['sortants']);
        $this->assertSame(1, $c['attente']);
        $this->assertSame(1, $c['urgents']);
        $this->assertSame(1, $c['archives']);
        $this->assertSame(1, $c['terminesSemaine']);

        // Chaque graphique n'affiche que les services (ou types) qui ont des données, jamais de ligne à zéro.
        \App\Models\Service::factory()->create(['nom' => 'Service Vide']);
        $page = Livewire::test(Statistiques::class)->set('periode', 'tout');
        $this->assertSame(['Service Alpha' => 4.0], $page->instance()->donneesGraphique('delai', 'service'));
        $this->assertSame(['Service Alpha' => 3], $page->instance()->donneesGraphique('recus', 'service'));
        $this->assertSame(['Facture' => 3], $page->instance()->donneesGraphique('recus', 'type'));

        // La moyenne est celle de chaque service (pas une moyenne globale).
        $page->assertSee('Moyenne de chaque service')->assertDontSee('Moyenne de tous les courriers');

        // Tous les graphiques qui ont des données s'affichent ensemble, chacun dans sa forme.
        $formes = collect($page->get('graphiques'))->pluck('forme')->unique()->sort()->values()->all();
        $this->assertSame(['anneau', 'barres'], $formes);
        $page->assertSee('Délai moyen de traitement par service')->assertSee('Courriers reçus par service')->assertSee('Courriers reçus par type de document');

        foreach (['jour', 'semaine', 'mois', 'annee'] as $periode) {
            $this->assertSame(4, Livewire::test(Statistiques::class)->set('periode', $periode)->get('total'));
        }
    }
}
