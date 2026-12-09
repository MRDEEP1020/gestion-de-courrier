<?php

namespace Tests\Feature;

use App\Livewire\Backend\Rapports;
use App\Models\Courrier;
use App\Models\Profil;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// page « Rapports » : choix du rapport + critères, export PDF / CSV.
class RapportsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['profil_id' => Profil::where('nom', 'Administrateur')->value('id')]);
    }

    private function courrier(array $a = []): Courrier
    {
        return Courrier::create($a + [
            'numero_reference' => 'GEC-2026-'.random_int(1, 999999), 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'Objet', 'type_document' => 'Lettre', 'mode_reception' => 'email',
        ]);
    }

    // Demande du 2026-11-26 : le rapport « Courriers » montre QUEL courrier est en retard (colonne Échéance, en rouge),
    // pas seulement le total en haut.
    public function test_le_courrier_en_retard_est_marque_dans_la_liste_du_rapport(): void
    {
        // La date limite est recalculée par le modèle (délais SLA) : on fixe la fin du chronomètre, l'autre critère du retard.
        $enRetard = $this->courrier(['numero_reference' => 'GEC-2026-900', 'statut' => 'en_traitement', 'chrono_fin_le' => now()->subDays(3)]);
        $aTemps = $this->courrier(['numero_reference' => 'GEC-2026-901', 'statut' => 'en_traitement', 'chrono_fin_le' => now()->addDays(5)]);
        $termine = $this->courrier(['numero_reference' => 'GEC-2026-902', 'statut' => 'traite', 'chrono_fin_le' => now()->subDays(3)]);

        $this->assertTrue($enRetard->fresh()->estEnRetard());
        $this->assertFalse($aTemps->fresh()->estEnRetard());
        $this->assertFalse($termine->fresh()->estEnRetard(), 'Un courrier traité n\'est plus en retard.');

        $html = view('pdf.rapport-liste', [
            'entete' => ['titre' => 'Liste', 'le' => 'x', 'par' => 'x', 'periode' => 'x', 'service' => 'x', 'filtres' => ''],
            'totaux' => [],
            'colonnes' => ['N° de référence', 'Échéance'],
            'lignes' => [
                ['GEC-2026-900', $enRetard->fresh()->echeanceAffichee().' EN RETARD'],
                ['GEC-2026-901', $aTemps->fresh()->echeanceAffichee()],
            ],
            'tronque' => false, 'limite' => 0,
        ])->render();

        $this->assertSame(1, substr_count($html, 'color: #DC2626; font-weight: bold'));
        $this->assertStringContainsString('EN RETARD', $html);
    }

    // Demande du 2026-11-26 (« Rapport des courriers en attente ») : « en attente » et « en retard » décrivent la situation
    // du jour. Avec la période par défaut (du 1er du mois à aujourd'hui), les courriers reçus avant étaient cachés.
    public function test_les_rapports_en_attente_et_en_retard_montrent_aussi_les_courriers_anciens(): void
    {
        $this->actingAs($this->admin());
        $this->courrier(['numero_reference' => 'GEC-2026-950', 'statut' => 'en_cours_de_transfert', 'date_mouvement' => now()->subMonths(2)]);
        $nouveau = $this->courrier(['numero_reference' => 'GEC-2026-951', 'statut' => 'en_attente_de_transfert', 'date_mouvement' => now()]);
        $this->courrier(['numero_reference' => 'GEC-2026-952', 'statut' => 'en_traitement', 'date_mouvement' => now()->subMonths(2), 'chrono_fin_le' => now()->subDays(10)]);

        $attente = Livewire::test(Rapports::class, ['famille' => 'courriers'])->set('rapport', 'attente');
        $attente->assertSet('dateDebut', now()->startOfMonth()->format('Y-m-d'))
            ->assertSee('Situation à ce jour')->assertDontSee('Date début');
        $this->assertSame(2, $attente->get('total'), 'Le courrier en attente depuis deux mois doit figurer.');

        $retard = Livewire::test(Rapports::class, ['famille' => 'courriers'])->set('rapport', 'retard');
        $this->assertTrue(Courrier::enRetard()->where('numero_reference', 'GEC-2026-952')->exists());
        $this->assertSame(Courrier::enRetard()->count(), $retard->get('total'), 'Tous les retards, quelle que soit la date de réception.');

        // La liste générale garde sa période : les courriers reçus il y a deux mois n'y sont pas.
        $this->assertSame(1, Livewire::test(Rapports::class, ['famille' => 'courriers'])->set('rapport', 'liste')->get('total'));

        // Colonnes du rapport « en attente » : depuis combien de temps, « Non transféré » au lieu d'un tiret, priorité lisible.
        $instance = $attente->instance();
        $jeu = (fn () => $this->jeu())->call($instance);
        $this->assertContains('Reçu il y a', $jeu['colonnes']);
        $this->assertNotContains('Sens', $jeu['colonnes']);
        $ligne = $jeu['ligne']($nouveau->fresh()->load('service'));
        $this->assertContains('Non transféré', $ligne);
        $this->assertContains('Aujourd\'hui', $ligne);
        $this->assertContains('Normale', $ligne);
        $this->assertSame(['En attente', 'À transférer', 'À accepter par le service', 'Information attendue', 'En retard'],
            array_column($jeu['totaux']($jeu['requete']), 0));
        $this->assertStringStartsWith('Situation au '.now()->format('d/m/Y'), (fn () => $this->entete())->call($instance)['periode']);
    }

    // Demande du 2026-11-26 : le PDF a sa propre adresse, régénérée à chaque chargement (F5 = données à jour).
    public function test_le_pdf_s_ouvre_sur_son_adresse_et_se_regenere_a_chaque_chargement(): void
    {
        $this->actingAs($this->admin());
        $this->courrier(['numero_reference' => 'GEC-2026-910']);

        // La page autour du PDF porte le titre du rapport et le logo NSIA (le PDF seul garde l'icône du navigateur).
        $this->get(route('rapports.pdf', ['famille' => 'courriers', 'rapport' => 'liste']))
            ->assertOk()->assertSee('Liste des courriers - GEC')->assertSee('favicon.ico?v=', false)
            ->assertSee(route('rapports.pdf.fichier', ['famille' => 'courriers', 'rapport' => 'liste']), false)
            // Bouton « Fermer » : ferme l'onglet, sinon revient à la page « Rapports ».
            ->assertSee('id="fermer"', false)->assertSee(__('Fermer'))
            ->assertSee('data-retour="'.route('rapports.index', ['famille' => 'courriers']).'"', false);

        $reponse = $this->get(route('rapports.pdf.fichier', ['famille' => 'courriers', 'rapport' => 'liste']));

        $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringStartsWith('%PDF', $reponse->getContent());
        $this->assertStringContainsString('inline', $reponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $reponse->headers->get('Cache-Control'));

        // Un nouveau courrier + un nouveau chargement : le document est refait, il n'est pas servi depuis une copie.
        $avant = strlen($reponse->getContent());
        foreach (range(1, 15) as $n) {
            $this->courrier(['numero_reference' => 'GEC-2026-92'.$n]);
        }
        $apres = strlen($this->get(route('rapports.pdf.fichier', ['famille' => 'courriers', 'rapport' => 'liste']))->getContent());
        $this->assertNotSame($avant, $apres);
    }

    public function test_l_adresse_du_pdf_respecte_les_droits_et_les_criteres(): void
    {
        // Sans le privilège de la famille : refusé comme la page.
        $this->actingAs(User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => 'Agent'])->id]));
        $this->get(route('rapports.pdf', ['famille' => 'transferts']))->assertForbidden();

        $this->actingAs($this->admin());
        $this->get(route('rapports.pdf', ['famille' => 'inconnue']))->assertNotFound();

        // Le bouton de la page pointe vers cette adresse, avec les critères en cours.
        $adresse = Livewire::test(Rapports::class, ['famille' => 'courriers'])
            ->set('rapport', 'retard')->set('priorite', 'urgente')->get('adressePdf');
        $this->assertStringContainsString('/rapports/courriers/pdf', $adresse);
        $this->assertStringContainsString('rapport=retard', $adresse);
        $this->assertStringContainsString('priorite=urgente', $adresse);
    }

    // Demande du 2026-11-26 (« décharge mais rien ») : le rapport des décharges lit les VRAIES décharges (remise de
    // l'original, numéro ACC-…), pas seulement les emprunts d'archives.
    public function test_le_rapport_des_decharges_liste_les_decharges_de_remise(): void
    {
        $admin = $this->admin();
        $courrier = $this->courrier(['numero_reference' => 'GEC-2026-930']);
        $service = \App\Models\Service::factory()->create(['nom' => 'Département Test']);
        $complete = \App\Models\TransfertService::create(['courrier_id' => $courrier->id, 'service_id' => $service->id, 'transfere_par_id' => $admin->id,
            'statut' => 'accepte', 'decide_par_id' => $admin->id, 'decide_le' => now(), 'numero_decharge' => 'ACC-2026-000001',
            'original_remis_le' => now(), 'reception_signee_le' => now()]);
        \App\Models\TransfertService::create(['courrier_id' => $courrier->id, 'service_id' => $service->id, 'transfere_par_id' => $admin->id,
            'statut' => 'accepte', 'decide_par_id' => $admin->id, 'decide_le' => now(), 'numero_decharge' => 'ACC-2026-000002']);
        $this->actingAs($admin);

        $page = Livewire::test(Rapports::class, ['famille' => 'decharges'])
            ->assertSet('rapport', 'decharges')->assertSee('Décharges de remise');
        $this->assertSame(2, $page->get('total'));

        // Filtres « signée / non signée », « remis / à remettre » et « acceptée par », lus sur les colonnes du PDF.
        $this->assertSame(1, Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('signe', 'oui')->get('total'));
        $this->assertSame(1, Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('signe', 'non')->get('total'));
        $this->assertSame(1, Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('remis', 'non')->get('total'));
        $this->assertSame(1, Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('remis', 'oui')->set('signe', 'oui')->get('total'));
        $this->assertSame(0, Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('remis', 'non')->set('signe', 'oui')->get('total'));
        $this->assertSame(2, Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('personne', (string) $admin->id)->get('total'));
        $this->assertSame(0, Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('personne', (string) ($admin->id + 999))->get('total'));
        $adresse = Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('signe', 'non')->get('adressePdf');
        $this->assertStringContainsString('signe=non', $adresse);
        $this->assertSame(1, Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('rapport', 'decharges_a_completer')->get('total'));

        // Les emprunts d'archives restent disponibles, séparément (aucun ici).
        $this->assertSame(0, Livewire::test(Rapports::class, ['famille' => 'decharges'])->set('rapport', 'emprunts')->get('total'));
        $this->get(route('rapports.pdf.fichier', ['famille' => 'decharges', 'rapport' => 'decharges']))->assertOk();
    }

    public function test_page_refusee_sans_le_privilege(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Rapports::class)->assertForbidden();
    }

    // une permission par famille : sans elle, ni page, ni menu, ni export.
    public function test_chaque_famille_a_sa_permission(): void
    {
        $user = User::factory()->create(['profil_id' => Profil::where('nom', 'Agent')->value('id')]);
        $this->actingAs($user);
        $this->assertSame([], Rapports::famillesAutorisees($user));
        Livewire::test(Rapports::class)->assertForbidden();

        $user->privilegesDirectes()->attach(\App\Models\Privilege::where('cle', 'statistiques.rapports_transferts')->value('id'));
        $user = $user->fresh();
        $this->actingAs($user);
        $this->assertSame(['transferts'], Rapports::famillesAutorisees($user));

        // Sans famille dans l'adresse : la première famille autorisée ; les autres restent fermées.
        Livewire::test(Rapports::class)->assertOk()->assertSee('Transferts aux services');
        Livewire::test(Rapports::class, ['famille' => 'transferts'])->assertOk();
        Livewire::test(Rapports::class, ['famille' => 'courriers'])->assertForbidden();
        Livewire::test(Rapports::class, ['famille' => 'dossiers'])->assertForbidden();

        $this->get(route('rapports.index', 'transferts'))->assertOk()->assertSee(route('rapports.index', 'transferts'), false)->assertDontSee(route('rapports.index', 'courriers'), false);
    }

    public function test_les_filtres_detailles_de_chaque_famille(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $agent = User::factory()->create(['name' => 'Agent Un']);
        $a = $this->courrier(['objet' => 'Facture eau', 'mode_reception' => 'poste', 'statut' => 'affecte']);
        $this->courrier(['objet' => 'Autre chose', 'statut' => 'enregistre']);
        \App\Models\Affectation::create(['courrier_id' => $a->id, 'user_id' => $agent->id, 'affecte_par_id' => $admin->id]);

        $page = Livewire::test(Rapports::class);
        $this->assertSame(1, $page->set('statut', 'affecte')->get('total'));
        $this->assertSame(2, $page->set('statut', '')->get('total'));
        $page->call('reinitialiserFiltres');
        $this->assertSame(2, $page->get('total'));

        $aff = Livewire::test(Rapports::class, ['famille' => 'affectations']);
        $this->assertSame(1, $aff->get('total'));
        $this->assertSame(1, $aff->set('personne', (string) $admin->id)->get('total'));
        $this->assertSame(0, $aff->set('personne', '999999')->get('total'));

        // Aucune combinaison de filtres ne casse une famille (requêtes valides, exports qui répondent).
        foreach (array_keys(Rapports::FAMILLES) as $famille) {
            $p = Livewire::test(Rapports::class, ['famille' => $famille]);
            foreach (['statut' => 'actif', 'personne' => (string) $admin->id, 'dossier' => '1', 'service' => '1', 'priorite' => 'urgente'] as $k => $v) {
                $p->set($k, $v);
            }
            $this->assertIsInt($p->get('total'), $famille);
            $p->call('exporterPdf')->assertFileDownloaded();
            $p->call('exporterCsv')->assertFileDownloaded();
        }
    }

    public function test_les_rapports_filtrent_et_les_exports_se_telechargent(): void
    {
        $this->actingAs($this->admin());
        $this->courrier(['priorite' => 'urgente']);
        $this->courrier(['sens' => 'sortant', 'statut' => 'archive']);
        $this->courrier(['statut' => 'en_attente_de_transfert']);

        $page = Livewire::test(Rapports::class)->assertOk()->assertSee('Générer le PDF');
        $this->assertSame(3, $page->get('total'));
        $this->assertSame(1, $page->set('rapport', 'urgents')->get('total'));
        $this->assertSame(1, $page->set('rapport', 'archives')->get('total'));
        $this->assertSame(1, $page->set('rapport', 'attente')->get('total'));
        $this->assertSame(1, $page->set('rapport', 'liste')->set('sens', 'sortant')->get('total'));
        $this->assertSame(0, $page->set('sens', '')->set('dateDebut', now()->addDay()->format('Y-m-d'))->get('total'));

        // Un rapport par type de données : chacun se calcule et s'exporte.
        $page->call('reinitialiserFiltres');
        foreach (Rapports::RAPPORTS as $cle => [, , $famille]) {
            $page = Livewire::test(Rapports::class, ['famille' => $famille])->set('rapport', $cle)->assertOk();
            $this->assertIsInt($page->get('total'), $cle);
            $page->call('exporterPdf')->assertFileDownloaded('rapport-'.$cle.'-'.now()->format('Y-m-d').'.pdf');
            $page->call('exporterCsv')->assertFileDownloaded('rapport-'.$cle.'-'.now()->format('Y-m-d').'.csv');
        }
        Livewire::test(Rapports::class)->set('rapport', 'inconnu')->assertOk();
        Livewire::test(Rapports::class, ['famille' => 'nimporte'])->assertNotFound();

        // Chaque sous-menu s'ouvre sur sa famille et la barre latérale les liste.
        $this->get(route('rapports.index', 'transferts'))->assertOk()->assertSee('Transferts aux services')->assertDontSee('Liste des courriers');
        $this->get(route('rapports.index'))->assertOk()->assertSee('Liste des courriers')
            ->assertSee(route('rapports.index', 'affectations'), false)->assertSee(route('rapports.index', 'decharges'), false);
    }
}
