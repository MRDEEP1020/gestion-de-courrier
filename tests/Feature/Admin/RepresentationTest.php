<?php

namespace Tests\Feature\Admin;

use App\Livewire\Backend\OrganisationIndex;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\OrganizationUnit;
use App\Models\Profil;
use App\Models\Representation;
use App\Models\Service;
use App\Models\User;
use App\Notifications\CourrierNotification;
use App\Notifications\OrganisationRattachementNotification;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

// Représentant du chef absent (2026-12-08) : pendant un congé, l'administrateur désigne pour une entité la personne
// qui accepte, refuse, affecte et reçoit les notifications avec les droits du chef, jusqu'à son retour.
class RepresentationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $agent;

    private User $chef;

    private User $interim;

    private OrganizationUnit $unite;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->admin = $this->utilisateur('Administrateur');
        $this->agent = $this->utilisateur('Agent');
        $this->chef = $this->utilisateur('Responsable de service');
        $this->service = Service::factory()->create(['nom' => 'Service Sinistres', 'responsable_id' => $this->chef->id]);
        $this->chef->update(['service_id' => $this->service->id]);
        $this->unite = OrganizationUnit::factory()->create([
            'type' => OrganizationUnit::TYPE_SERVICE,
            'name' => 'Service Sinistres',
            'service_id' => $this->service->id,
            'responsible_user_id' => $this->chef->id,
        ]);
        // Prend un collaborateur, qui n'a pas lui-même les droits du chef.
        $this->interim = $this->utilisateur('Collaborateur', $this->service);
    }

    private function utilisateur(string $nomProfil, ?Service $service = null): User
    {
        return User::factory()->create([
            'profil_id' => Profil::firstOrCreate(['nom' => $nomProfil])->id,
            'service_id' => $service?->id,
        ]);
    }

    private function frais(User $user): User
    {
        return User::find($user->id);
    }

    private function representer(array $attributs = []): Representation
    {
        return Representation::create(array_merge([
            'service_id' => $this->service->id,
            'titulaire_id' => $this->chef->id,
            'representant_id' => $this->interim->id,
            'debut_le' => now()->subHour(),
            'cree_par_id' => $this->admin->id,
        ], $attributs));
    }

    private function courrierTransfere(): Courrier
    {
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-'.now()->year.'-TST-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'sens' => 'entrant',
            'date_mouvement' => now(),
            'objet' => 'Déclaration de sinistre',
            'type_document' => 'Lettre',
            'mode_reception' => 'depot_physique',
            'statut' => 'en_attente_de_transfert',
        ]);
        CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $this->agent->id, 'action' => 'creation']);
        app(WorkflowService::class)->transfererAuService($courrier, $this->service, $this->agent);

        return $courrier->refresh();
    }

    // ===== Droits du représentant =====

    public function test_le_representant_actif_accepte_avec_les_droits_du_chef(): void
    {
        $courrier = $this->courrierTransfere();
        $this->assertFalse($this->frais($this->interim)->can('accepterTransfert', $courrier), 'sans représentation, rien');

        $this->representer();

        $this->assertTrue($this->frais($this->interim)->can('accepterTransfert', $courrier));
        $this->assertTrue($this->frais($this->chef)->can('accepterTransfert', $courrier), 'le chef garde son accès');

        app(WorkflowService::class)->accepterTransfert($courrier, $this->frais($this->interim));

        $this->assertTrue(CourrierHistorique::where('courrier_id', $courrier->id)
            ->where('auteur_id', $this->interim->id)
            ->where('commentaire', 'like', 'Accepté par '.$this->interim->name.', représentant de '.$this->chef->name.'%')
            ->exists(), 'l\'historique nomme le représentant et le chef remplacé');
    }

    public function test_le_representant_voit_et_affecte_les_courriers_de_lentite(): void
    {
        $this->representer();
        $courrier = $this->courrierTransfere();
        $workflow = app(WorkflowService::class);
        $workflow->accepterTransfert($courrier, $this->frais($this->interim));
        $workflow->signerReceptionOriginal($courrier->refresh(), $this->frais($this->chef));

        $this->assertTrue($this->frais($this->interim)->can('view', $courrier->refresh()));
        $this->assertTrue($this->frais($this->interim)->can('affecterPremiere', $courrier));
    }

    public function test_le_representant_recoit_les_notifications_du_chef(): void
    {
        $this->representer();

        $this->courrierTransfere();

        Notification::assertSentTo($this->frais($this->interim), CourrierNotification::class);
        Notification::assertSentTo($this->frais($this->chef), CourrierNotification::class);
    }

    public function test_une_representation_terminee_expiree_ou_programmee_ne_donne_aucun_droit(): void
    {
        $courrier = $this->courrierTransfere();

        foreach ([
            'terminée' => ['termine_le' => now()->subMinute(), 'termine_par_id' => $this->admin->id],
            'expirée' => ['debut_le' => now()->subDays(10), 'fin_le' => now()->subDay()],
            'programmée' => ['debut_le' => now()->addDay()],
        ] as $cas => $attributs) {
            $representation = $this->representer($attributs);

            $this->assertFalse($this->frais($this->interim)->can('accepterTransfert', $courrier), "représentation {$cas}");

            $representation->delete();
        }
    }

    public function test_le_representant_na_les_droits_que_sur_son_entite(): void
    {
        $this->representer();
        $autreChef = $this->utilisateur('Responsable de service');
        $autreService = Service::factory()->create(['responsable_id' => $autreChef->id]);
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-'.now()->year.'-TST-999999',
            'sens' => 'entrant',
            'date_mouvement' => now(),
            'objet' => 'Autre entité',
            'type_document' => 'Lettre',
            'mode_reception' => 'depot_physique',
            'statut' => 'en_attente_de_transfert',
        ]);
        app(WorkflowService::class)->transfererAuService($courrier, $autreService, $this->agent);

        $this->assertFalse($this->frais($this->interim)->can('accepterTransfert', $courrier->refresh()));
    }

    // ===== Organisation : désigner et arrêter =====

    public function test_ladministrateur_designe_un_representant_qui_est_prevenu(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(OrganisationIndex::class)
            ->call('selectionnerNoeud', $this->unite->id)
            ->set('ongletDetail', 'responsable')
            ->set('representantId', $this->interim->id)
            ->set('representationFin', now()->addDays(14)->format('Y-m-d'))
            ->set('representationMotif', 'Congé annuel')
            ->call('definirRepresentant')
            ->assertHasNoErrors()
            ->assertSee($this->interim->name)
            ->assertSee('Congé annuel');

        $representation = Representation::sole();
        $this->assertTrue($representation->estActive());
        $this->assertSame($this->chef->id, $representation->titulaire_id);
        $this->assertSame($this->admin->id, $representation->cree_par_id);
        $this->assertTrue($representation->fin_le->isSameDay(now()->addDays(14)));
        $this->assertSame($this->interim->id, $this->service->representantActif()?->id);
        Notification::assertSentTo($this->interim, OrganisationRattachementNotification::class, fn ($n) => $n->action === 'representant');
    }

    public function test_une_nouvelle_designation_remplace_la_precedente(): void
    {
        $ancienne = $this->representer();
        $autre = $this->utilisateur('Collaborateur', $this->service);
        $this->actingAs($this->admin);

        Livewire::test(OrganisationIndex::class)
            ->call('selectionnerNoeud', $this->unite->id)
            ->set('representantId', $autre->id)
            ->call('definirRepresentant')
            ->assertHasNoErrors();

        $this->assertNotNull($ancienne->fresh()->termine_le);
        $this->assertSame(1, Representation::actives()->count());
        $this->assertSame($autre->id, Representation::actives()->sole()->representant_id);
    }

    public function test_mettre_fin_a_la_representation_au_retour_du_chef(): void
    {
        $representation = $this->representer();
        $this->actingAs($this->admin);

        Livewire::test(OrganisationIndex::class)
            ->call('selectionnerNoeud', $this->unite->id)
            ->call('terminerRepresentation', $representation->id);

        $this->assertFalse($representation->fresh()->estActive());
        $this->assertSame($this->admin->id, $representation->fresh()->termine_par_id);
        Notification::assertSentTo($this->interim, OrganisationRattachementNotification::class, fn ($n) => $n->action === 'representation_terminee');
    }

    public function test_le_titulaire_ne_peut_pas_etre_son_propre_representant(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(OrganisationIndex::class)
            ->call('selectionnerNoeud', $this->unite->id)
            ->set('representantId', $this->chef->id)
            ->call('definirRepresentant')
            ->assertHasErrors('representantId');

        $this->assertSame(0, Representation::count());
    }

    public function test_un_debut_dans_le_passe_ou_une_fin_avant_le_debut_sont_refuses(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(OrganisationIndex::class)
            ->call('selectionnerNoeud', $this->unite->id)
            ->set('representantId', $this->interim->id)
            ->set('representationDebut', now()->subDays(2)->format('Y-m-d'))
            ->call('definirRepresentant')
            ->assertHasErrors('representationDebut')
            ->set('representationDebut', now()->addDays(5)->format('Y-m-d'))
            ->set('representationFin', now()->addDays(2)->format('Y-m-d'))
            ->call('definirRepresentant')
            ->assertHasErrors('representationFin');

        $this->assertSame(0, Representation::count());
    }

    public function test_sans_le_privilege_on_ne_designe_pas_de_representant(): void
    {
        $this->assertFalse($this->chef->hasPrivilege('organisation.representants'));
        $this->assertTrue($this->admin->hasPrivilege('organisation.representants'));

        $gestionnaire = $this->utilisateur('Responsable de service');
        $gestionnaire->privilegesDirectes()->attach(\App\Models\Privilege::where('cle', 'organisation.view')->value('id'));
        $this->actingAs($gestionnaire);

        Livewire::test(OrganisationIndex::class)
            ->call('selectionnerNoeud', $this->unite->id)
            ->set('representantId', $this->interim->id)
            ->call('definirRepresentant')
            ->assertForbidden();

        $this->assertSame(0, Representation::count());
    }
}
