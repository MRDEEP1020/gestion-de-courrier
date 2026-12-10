<?php

namespace Tests\Feature\Courriers;

use App\Livewire\Backend\Decharges;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\OrganizationUnit;
use App\Models\Profil;
use App\Models\Service;
use App\Models\TransfertService;
use App\Models\User;
use App\Notifications\CourrierNotification;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

// Décharge de groupe (note manuscrite du 2026-12-08) : seul le chef de l'entité accepte ; ensuite n'importe qui
// de l'entité ou d'une unité placée sous elle signe la décharge à la réception de l'original papier. La première
// signature verrouille la décharge et ouvre le courrier au signataire ; avant, les membres ne voient que l'enveloppe.
//
//   Direction Générale (Site, $dg)
//     ├── Direction du Développement Commercial ($chefDdc, membre $membreDdc)
//     │     └── Service Santé ($chefSante, membre $membreDdcBis)
//     └── Service Juridique ($chefJuridique, membre $membreJuridique)
class DechargeGroupeTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private User $chefDdc;

    private User $membreDdc;

    // Autre membre de la même entité que $membreDdc.
    private User $membreDdcBis;

    // Membre d'une sous-unité : ne voit ni ne signe rien de l'entité au-dessus.
    private User $membreSousUnite;

    private User $membreJuridique;

    private Service $serviceDdc;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->agent = $this->utilisateur('Agent');
        $site = $this->unite(OrganizationUnit::TYPE_SITE, 'Direction Générale', null, $this->utilisateur('DG'));
        $this->chefDdc = $this->utilisateur('Responsable de service');
        $ddc = $this->unite(OrganizationUnit::TYPE_DIRECTION, 'Direction du Développement Commercial', $site, $this->chefDdc);
        $sante = $this->unite(OrganizationUnit::TYPE_SERVICE, 'Service Santé', $ddc, $this->utilisateur('Responsable de service'));
        $juridique = $this->unite(OrganizationUnit::TYPE_SERVICE, 'Service Juridique', $site, $this->utilisateur('Responsable de service'));

        $this->serviceDdc = $ddc->service;
        $this->membreDdc = $this->utilisateur('Collaborateur', $ddc->service);
        $this->membreDdcBis = $this->utilisateur('Collaborateur', $ddc->service);
        $this->membreSousUnite = $this->utilisateur('Collaborateur', $sante->service);
        $this->membreJuridique = $this->utilisateur('Collaborateur', $juridique->service);
    }

    private function utilisateur(string $nomProfil, ?Service $service = null): User
    {
        return User::factory()->create([
            'profil_id' => Profil::firstOrCreate(['nom' => $nomProfil])->id,
            'service_id' => $service?->id,
        ]);
    }

    private function unite(string $type, string $nom, ?OrganizationUnit $parent, User $chef): OrganizationUnit
    {
        $service = Service::factory()->create(['nom' => $nom, 'responsable_id' => $chef->id]);
        $chef->update(['service_id' => $service->id]);

        return OrganizationUnit::factory()->create([
            'type' => $type,
            'name' => $nom,
            'parent_id' => $parent?->id,
            'service_id' => $service->id,
            'responsible_user_id' => $chef->id,
        ]);
    }

    private function courrierAccepte(array $attributs = []): Courrier
    {
        $courrier = Courrier::create(array_merge([
            'numero_reference' => 'GEC-'.now()->year.'-TST-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'sens' => 'entrant',
            'date_mouvement' => now(),
            'objet' => 'Demande de partenariat',
            'expediteur_organisation' => 'TBS SARL',
            'type_document' => 'Lettre',
            'mode_reception' => 'depot_physique',
            'statut' => 'en_attente_de_transfert',
        ], $attributs));
        CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $this->agent->id, 'action' => 'creation']);

        $workflow = app(WorkflowService::class);
        $workflow->transfererAuService($courrier, $this->serviceDdc, $this->agent);
        $workflow->accepterTransfert($courrier->refresh(), $this->chefDdc->fresh());

        return $courrier->refresh();
    }

    private function frais(User $user): User
    {
        return User::find($user->id);
    }

    public function test_accepter_ne_signe_plus_la_decharge_et_reste_reserve_au_chef(): void
    {
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-'.now()->year.'-TST-000001',
            'sens' => 'entrant',
            'date_mouvement' => now(),
            'objet' => 'Objet',
            'type_document' => 'Lettre',
            'mode_reception' => 'depot_physique',
            'statut' => 'en_attente_de_transfert',
        ]);
        app(WorkflowService::class)->transfererAuService($courrier, $this->serviceDdc, $this->agent);

        $this->assertFalse($this->frais($this->membreDdc)->can('accepterTransfert', $courrier->refresh()), 'un membre n\'accepte pas');
        $this->assertTrue($this->frais($this->chefDdc)->can('accepterTransfert', $courrier));

        $transfert = app(WorkflowService::class)->accepterTransfert($courrier, $this->frais($this->chefDdc));

        $this->assertNull($transfert->fresh()->reception_signee_le, 'l\'acceptation ne signe plus la décharge');
    }

    public function test_les_membres_de_lentite_peuvent_signer_pas_ceux_dune_sous_unite(): void
    {
        $courrier = $this->courrierAccepte();

        $this->assertTrue($this->frais($this->membreDdc)->can('signerReceptionOriginal', $courrier), 'membre de l\'entité');
        $this->assertFalse($this->frais($this->membreSousUnite)->can('signerReceptionOriginal', $courrier), 'une sous-unité ne signe pas pour l\'entité au-dessus');
        $this->assertTrue($this->frais($this->chefDdc)->can('signerReceptionOriginal', $courrier), 'le chef aussi');
    }

    public function test_hors_entite_et_agent_qui_a_transfere_ne_signent_pas(): void
    {
        $courrier = $this->courrierAccepte();

        $this->assertFalse($this->frais($this->membreJuridique)->can('signerReceptionOriginal', $courrier), 'autre entité');
        $this->assertFalse($this->frais($this->agent)->can('signerReceptionOriginal', $courrier), 'l\'agent qui a transféré');
    }

    public function test_la_premiere_signature_verrouille_la_decharge(): void
    {
        $courrier = $this->courrierAccepte();
        $workflow = app(WorkflowService::class);

        $transfert = $workflow->signerReceptionOriginal($courrier, $this->frais($this->membreDdcBis));

        $this->assertSame($this->membreDdcBis->id, $transfert->fresh()->reception_signee_par_id);
        $this->assertNotNull($transfert->fresh()->original_remis_le, 'la signature vaut remise de l\'original');
        $this->assertTrue($courrier->refresh()->dechargeTerminee());
        $this->assertFalse($this->frais($this->membreDdc)->can('signerReceptionOriginal', $courrier), 'plus personne ne signe ensuite');

        $this->expectException(RuntimeException::class);
        $workflow->signerReceptionOriginal($courrier, $this->frais($this->membreDdc));
    }

    public function test_le_signataire_voit_le_courrier_les_autres_membres_non(): void
    {
        $courrier = $this->courrierAccepte();

        $this->assertFalse($this->frais($this->membreDdcBis)->can('view', $courrier), 'enveloppe seulement avant la signature');

        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdcBis));
        $courrier->refresh();

        $this->assertTrue($this->frais($this->membreDdcBis)->can('view', $courrier));
        $this->assertTrue(Courrier::visiblePar($this->frais($this->membreDdcBis))->whereKey($courrier->id)->exists(), 'aussi dans les listes');
        $this->assertFalse($this->frais($this->membreDdc)->can('view', $courrier));
        $this->assertTrue($this->frais($this->chefDdc)->can('view', $courrier));
    }

    public function test_le_chef_et_lagent_sont_prevenus_de_la_signature(): void
    {
        $courrier = $this->courrierAccepte();

        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdc));

        foreach ([$this->chefDdc, $this->agent] as $destinataire) {
            Notification::assertSentTo($destinataire, CourrierNotification::class, fn ($n) => $n->action === 'decharge_signee');
        }
        $this->assertDatabaseHas('courrier_historiques', ['courrier_id' => $courrier->id, 'auteur_id' => $this->membreDdc->id, 'action' => 'reception_original_signee']);
    }

    public function test_le_chef_naffecte_quapres_la_decharge(): void
    {
        $courrier = $this->courrierAccepte();
        $this->assertFalse($this->frais($this->chefDdc)->can('affecterPremiere', $courrier));

        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdc));

        $this->assertTrue($this->frais($this->chefDdc)->can('affecterPremiere', $courrier->refresh()));
    }

    // ===== Page « Décharges », onglet « À décharger » =====

    public function test_longlet_a_decharger_montre_lenveloppe_aux_membres_seulement(): void
    {
        $courrier = $this->courrierAccepte();
        $numero = $courrier->dernierTransfert->numero_decharge;

        $this->actingAs($this->membreDdcBis);
        Livewire::test(Decharges::class)
            ->assertSet('onglet', Decharges::ONGLET_A_DECHARGER)
            ->assertDontSee($numero)
            ->assertSee($courrier->numero_reference)
            ->assertSee('Signer la décharge');

        $this->actingAs($this->membreJuridique);
        Livewire::test(Decharges::class)->assertDontSee($courrier->numero_reference);
    }

    // Les courriers transférés à l'entité s'y voient dès leur arrivée ; seul le chef accepte, puis n'importe qui signe.
    public function test_la_page_reunit_les_courriers_a_accepter_et_a_signer(): void
    {
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-'.now()->year.'-ATT-000001',
            'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'En attente', 'expediteur_organisation' => 'ACME',
            'type_document' => 'Lettre', 'mode_reception' => 'depot_physique', 'statut' => 'en_attente_de_transfert',
        ]);
        CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $this->agent->id, 'action' => 'creation']);
        app(WorkflowService::class)->transfererAuService($courrier, $this->serviceDdc, $this->agent);
        $transfert = $courrier->refresh()->dernierTransfert;

        // Un membre de l'entité le voit, sans pouvoir l'accepter.
        $this->actingAs($this->frais($this->membreDdcBis));
        Livewire::test(Decharges::class)
            ->assertSee($courrier->numero_reference)
            ->assertSee('À accepter')
            ->assertSee('Accepter et signer')
            ->assertDontSee('En attente d\'acceptation')
            ->call('preparerAcceptation', $transfert->id)
            ->assertForbidden();

        // Hors de l'entité, rien.
        $this->actingAs($this->frais($this->membreJuridique));
        Livewire::test(Decharges::class)->assertDontSee($courrier->numero_reference);

        // Le chef accepte depuis la liste, et la décharge passe à signer.
        $this->actingAs($this->frais($this->chefDdc));
        Livewire::test(Decharges::class)
            ->assertSee('Accepter')
            ->call('preparerAcceptation', $transfert->id)
            ->assertSet('transfertAAccepter', $transfert->id)
            ->call('accepter')
            ->assertSet('transfertAAccepter', null)
            ->assertSee('À signer');

        $this->assertSame('accepte', $transfert->fresh()->statut);

        $this->actingAs($this->frais($this->membreDdcBis));
        Livewire::test(Decharges::class)->assertSee('Signer la décharge');
    }

    // Un seul bouton accepte puis signe : le chef qui reçoit l'original lui-même n'a plus deux étapes.
    public function test_accepter_et_signer_dun_seul_geste(): void
    {
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-'.now()->year.'-ATT-000002',
            'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'Combiné', 'expediteur_organisation' => 'ACME',
            'type_document' => 'Lettre', 'mode_reception' => 'depot_physique', 'statut' => 'en_attente_de_transfert',
        ]);
        CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $this->agent->id, 'action' => 'creation']);
        app(WorkflowService::class)->transfererAuService($courrier, $this->serviceDdc, $this->agent);
        $transfert = $courrier->refresh()->dernierTransfert;

        $this->actingAs($this->frais($this->chefDdc));
        Livewire::test(Decharges::class)
            ->assertSee('Accepter et signer')
            ->call('preparerAcceptation', $transfert->id, true)
            ->assertSet('signerAussi', true)
            ->call('accepter')
            ->assertSet('transfertAAccepter', null);

        $transfert->refresh();
        $this->assertSame('accepte', $transfert->statut);
        $this->assertSame($this->chefDdc->id, $transfert->reception_signee_par_id);
        $this->assertNotNull($transfert->original_remis_le);
        $this->assertTrue($this->frais($this->chefDdc)->can('affecterPremiere', $courrier->refresh()));

        // Un seul geste = une seule notification pour l'accueil (« Décharge signée »), pas « Transfert accepté » en plus.
        Notification::assertSentTo($this->agent, CourrierNotification::class, fn ($n) => $n->action === 'decharge_signee');
        Notification::assertNotSentTo($this->agent, CourrierNotification::class, fn ($n) => $n->action === 'transfert_accepte');
    }

    // Toute personne de l'entité accepte et signe d'un seul geste ; accepter seul reste au chef.
    public function test_nimporte_qui_de_lentite_accepte_et_signe_dun_seul_geste(): void
    {
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-'.now()->year.'-ATT-000003',
            'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'Pour tous', 'expediteur_organisation' => 'ACME',
            'type_document' => 'Lettre', 'mode_reception' => 'depot_physique', 'statut' => 'en_attente_de_transfert',
        ]);
        CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $this->agent->id, 'action' => 'creation']);
        app(WorkflowService::class)->transfererAuService($courrier, $this->serviceDdc, $this->agent);
        $transfert = $courrier->refresh()->dernierTransfert;

        // Hors de l'entité, ni l'un ni l'autre.
        $this->actingAs($this->frais($this->membreJuridique));
        Livewire::test(Decharges::class)->call('preparerAcceptation', $transfert->id, true)->assertForbidden();

        // Accepter seul reste réservé au chef.
        $this->actingAs($this->frais($this->membreDdcBis));
        Livewire::test(Decharges::class)->call('preparerAcceptation', $transfert->id)->assertForbidden();

        // Un autre membre de l'entité accepte et signe.
        Livewire::test(Decharges::class)
            ->call('preparerAcceptation', $transfert->id, true)
            ->call('accepter')
            ->assertHasNoErrors();

        $transfert->refresh();
        $this->assertSame('accepte', $transfert->statut);
        $this->assertSame($this->membreDdcBis->id, $transfert->decide_par_id);
        $this->assertSame($this->membreDdcBis->id, $transfert->reception_signee_par_id);
        $this->assertTrue($this->frais($this->chefDdc)->can('affecterPremiere', $courrier->refresh()));
    }

    public function test_le_filtre_statut_na_quune_option_pour_accepter_et_signer(): void
    {
        $this->courrierAccepte();
        $this->actingAs($this->frais($this->membreDdcBis));

        Livewire::test(Decharges::class)
            ->assertSeeInOrder(['À accepter et signer', 'Signées par moi'])
            ->assertDontSeeHtml('value="a_accepter"')
            ->assertDontSeeHtml('value="seulement_a_signer"');
    }

    // « Tous » (y compris ce que d'autres ont signé) est pour le responsable et les membres de l'entité, pas pour les autres.
    public function test_le_filtre_tous_est_pour_le_responsable_et_ses_membres(): void
    {
        $courrier = $this->courrierAccepte();
        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdc));

        foreach ([$this->chefDdc, $this->membreDdcBis] as $utilisateur) {
            $this->actingAs($this->frais($utilisateur));
            Livewire::test(Decharges::class)
                ->assertSeeHtml('value="tous"')
                ->set('filtre', 'tous')
                ->assertSee($courrier->numero_reference)
                ->assertSee('Signé par '.$this->membreDdc->name);
        }

        // Un membre d'une autre entité ne voit rien de celle-ci.
        $this->actingAs($this->frais($this->membreJuridique));
        Livewire::test(Decharges::class)->set('filtre', 'tous')->assertDontSee($courrier->numero_reference);
    }

    // Chacun ne voit que SES courriers : ni l'entité au-dessus, ni les autres, ni dans la liste des entités.
    public function test_chacun_ne_voit_que_les_courriers_de_sa_propre_entite(): void
    {
        $courrier = $this->courrierAccepte();

        $this->actingAs($this->frais($this->membreSousUnite));
        Livewire::test(Decharges::class)
            ->assertDontSee($courrier->numero_reference)
            ->set('filtre', 'tous')
            ->assertDontSee($courrier->numero_reference);

        $this->actingAs($this->frais($this->membreDdc));
        $composant = Livewire::test(Decharges::class)->assertSee($courrier->numero_reference);

        // La liste des entités ne propose que la sienne.
        $this->assertSame([$this->serviceDdc->id], $composant->viewData('services')->pluck('id')->all());
    }

    public function test_un_pli_confidentiel_cache_objet_et_expediteur_sur_lenveloppe(): void
    {
        $this->membreDdc->update(['niveau_confidentialite' => 3]);
        $courrier = $this->courrierAccepte(['confidentialite' => 3, 'objet' => 'Objet très secret', 'expediteur_organisation' => 'Expéditeur caché']);

        $this->actingAs($this->frais($this->membreDdc));
        Livewire::test(Decharges::class)
            ->assertSee($courrier->numero_reference)
            ->assertSee('Pli confidentiel')
            ->assertDontSee('Objet très secret')
            ->assertDontSee('Expéditeur caché');

        // Un niveau insuffisant ne voit même pas l'enveloppe.
        $this->actingAs($this->membreDdcBis);
        Livewire::test(Decharges::class)->assertDontSee($courrier->numero_reference);
    }

    public function test_signer_depuis_la_page_decharges(): void
    {
        $courrier = $this->courrierAccepte();
        $transfert = $courrier->dernierTransfert;

        $this->actingAs($this->membreDdcBis);
        Livewire::test(Decharges::class)
            ->call('preparerSignature', $transfert->id)
            ->assertSet('transfertASigner', $transfert->id)
            ->call('signer')
            ->assertSet('transfertASigner', null)
            ->set('filtre', 'signees_par_moi')
            ->assertSee($courrier->numero_reference)
            ->assertSee('Ouvrir');

        $this->assertSame($this->membreDdcBis->id, $transfert->fresh()->reception_signee_par_id);
    }

    public function test_une_decharge_deja_signee_ne_se_signe_pas_une_seconde_fois_depuis_la_page(): void
    {
        $courrier = $this->courrierAccepte();
        $transfert = $courrier->dernierTransfert;

        $this->actingAs($this->membreDdcBis);
        $page = Livewire::test(Decharges::class)->call('preparerSignature', $transfert->id);

        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdc));

        $page->call('signer')->assertSet('transfertASigner', null);
        $this->assertSame($this->membreDdc->id, $transfert->fresh()->reception_signee_par_id);
    }

    public function test_hors_entite_la_signature_est_refusee_meme_en_appelant_la_methode(): void
    {
        $transfert = $this->courrierAccepte()->dernierTransfert;

        $this->actingAs($this->membreJuridique);
        Livewire::test(Decharges::class)
            ->call('preparerSignature', $transfert->id)
            ->assertForbidden();

        $this->assertNull($transfert->fresh()->reception_signee_le);
    }

    public function test_sans_aucun_des_deux_privileges_la_page_est_refusee(): void
    {
        $this->actingAs($this->utilisateur('Profil sans droits'));

        Livewire::test(Decharges::class)->assertForbidden();
    }

    public function test_laccueil_garde_le_suivi_des_decharges(): void
    {
        $courrier = $this->courrierAccepte();

        $this->actingAs($this->agent);
        Livewire::test(Decharges::class)
            ->assertSet('onglet', Decharges::ONGLET_SUIVI)
            ->assertSee($courrier->dernierTransfert->numero_decharge)
            ->assertSee('À signer');
    }

    public function test_le_pdf_porte_le_nom_du_signataire_pour_le_compte_de_lentite(): void
    {
        $courrier = $this->courrierAccepte();
        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdcBis));
        $transfert = TransfertService::with('service', 'transferePar', 'decidePar', 'originalRemisPar', 'receptionSigneePar')->find($courrier->dernierTransfert->id);

        $html = view('pdf.decharge-remise', ['transfert' => $transfert, 'courrier' => $courrier->load('piecesJointes')])->render();

        $this->assertStringContainsString('Je soussigné(e), <strong>'.e($this->membreDdcBis->name).'</strong>, pour le compte de', $html);
        $this->assertStringContainsString('Signé électroniquement dans GEC', $html);
    }

    // ===== « Voir la décharge » seulement une fois signée (demande du 2026-12-08) =====

    // Seul le service courrier (privilège « Voir et imprimer la décharge ») ouvre le document, une fois signé depuis la page.
    public function test_seul_lagent_voit_la_decharge_et_seulement_signee_depuis_la_page(): void
    {
        $courrier = $this->courrierAccepte();
        $transfert = $courrier->dernierTransfert;
        $agent = $this->frais(User::findOrFail($transfert->transfere_par_id));

        $this->actingAs($agent);
        Livewire::test(Decharges::class)
            ->assertSee($transfert->numero_decharge)
            ->assertDontSee('Voir la décharge');

        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdcBis));

        Livewire::test(Decharges::class)
            ->set('filtre', 'signees')
            ->assertSee('Voir la décharge')
            ->assertSeeHtml(route('transferts.decharge.page', $transfert));

        // Le signataire garde une liste de courriers, sans document ni numéro de décharge.
        $this->actingAs($this->frais($this->membreDdcBis));
        Livewire::test(Decharges::class)
            ->set('filtre', 'signees_par_moi')
            ->assertSee($courrier->numero_reference)
            ->assertSee('Signé par '.$this->membreDdcBis->name)
            ->assertSee('Ouvrir')
            ->assertDontSee('Voir la décharge')
            ->assertDontSee($transfert->numero_decharge);
        $this->get(route('transferts.decharge', $transfert))->assertForbidden();
    }

    public function test_voir_la_decharge_ouvre_une_page_reservee_a_lagent(): void
    {
        $courrier = $this->courrierAccepte();
        $transfert = $courrier->dernierTransfert;
        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdcBis));

        $this->actingAs($this->frais(User::findOrFail($transfert->transfere_par_id)));
        $this->get(route('transferts.decharge.page', $transfert))
            ->assertOk()
            ->assertSee('Décharge N° '.$transfert->numero_decharge)
            ->assertSee(route('transferts.decharge', $transfert), false)
            ->assertSee('Fermer');

        $this->actingAs($this->frais($this->chefDdc));
        $this->get(route('transferts.decharge.page', $transfert))->assertForbidden();
    }

    // Le PDF s'affiche dans le cadre de la page de GEC, jamais dans un site extérieur.
    public function test_la_decharge_saffiche_dans_un_cadre_de_gec_seulement(): void
    {
        $courrier = $this->courrierAccepte();
        $transfert = $courrier->dernierTransfert;
        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdcBis));

        $this->actingAs($this->frais(User::findOrFail($transfert->transfere_par_id)));
        $this->get(route('transferts.decharge', $transfert))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");

        // Les autres pages gardent l'interdiction de tout cadre.
        $this->get(route('courriers.show', $courrier->id))->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_la_fiche_montre_voir_la_decharge_a_lagent_et_seulement_la_signature_aux_autres(): void
    {
        $courrier = $this->courrierAccepte();
        $transfert = $courrier->dernierTransfert;
        $agent = $this->frais(User::findOrFail($transfert->transfere_par_id));

        $this->actingAs($agent);
        Livewire::test(\App\Livewire\Backend\ShowCourrier::class, ['courrierId' => $courrier->id])
            ->assertDontSee('Voir la décharge')
            ->assertSee('Imprimer la décharge');

        app(WorkflowService::class)->signerReceptionOriginal($courrier, $this->frais($this->membreDdcBis));

        Livewire::test(\App\Livewire\Backend\ShowCourrier::class, ['courrierId' => $courrier->id])
            ->assertSee('Voir la décharge')
            ->assertSeeHtml(route('transferts.decharge.page', $transfert));

        $this->actingAs($this->frais($this->chefDdc));
        Livewire::test(\App\Livewire\Backend\ShowCourrier::class, ['courrierId' => $courrier->id])
            ->assertSee('Décharge signée par '.$this->membreDdcBis->name)
            ->assertDontSee('Voir la décharge')
            ->assertDontSee('Imprimer la décharge');
    }

    public function test_la_fiche_du_courrier_na_plus_donglet_pieces_jointes(): void
    {
        $courrier = $this->courrierAccepte();

        $this->actingAs($this->chefDdc);
        Livewire::test(\App\Livewire\Backend\ShowCourrier::class, ['courrierId' => $courrier->id, 'ongletInitial' => 'pieces-jointes'])
            ->assertSet('ongletInitial', 'general')
            ->assertDontSeeHtml("onglet = 'pieces-jointes'");
    }
}
