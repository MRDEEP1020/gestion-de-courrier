<?php

namespace Tests\Feature;

use App\Livewire\Backend\SecuriteAudit;
use App\Livewire\Backend\UserList;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\OrganizationUnit;
use App\Models\Privilege;
use App\Models\Profil;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// catégorie ACCÈS : sessions
// d'un compte désactivé, privilèges « _tout » bornés à la consultation,
// changement d'email d'un compte plus puissant, actions de conservation
// limitées aux archives.
class SecuriteAccesTest extends TestCase
{
    use RefreshDatabase;

    private function utilisateur(string $profil, array $attributs = [], array $privileges = []): User
    {
        $user = User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => $profil])->id, ...$attributs]);
        $user->privilegesDirectes()->attach(Privilege::whereIn('cle', $privileges)->pluck('id'));

        return $user->fresh();
    }

    private function courrier(?User $createur, array $attributs = []): Courrier
    {
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-2026-TST-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'sens' => 'entrant',
            'date_mouvement' => now(),
            'objet' => 'Courrier',
            'type_document' => 'Lettre',
            'mode_reception' => 'email',
            'statut' => 'en_attente_de_transfert',
            ...$attributs,
        ]);

        if ($createur) {
            CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $createur->id, 'action' => 'creation']);
        }

        return $courrier;
    }

    // ===== 5. Authentification =====

    public function test_un_compte_actif_garde_sa_session(): void
    {
        $this->actingAs($this->utilisateur('Collaborateur'))->get(route('profile.edit'))->assertOk();
    }

    public function test_un_compte_desactive_perd_sa_session_deja_ouverte(): void
    {
        $user = $this->utilisateur('Collaborateur');
        $this->actingAs($user);
        $user->update(['actif' => false]);

        $this->get(route('profile.edit'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertGuest();
    }

    public function test_une_action_livewire_dun_compte_desactive_est_refusee(): void
    {
        $this->actingAs($this->utilisateur('Collaborateur', ['actif' => false]));

        $this->withHeaders(['X-Livewire' => 'true'])->get(route('profile.edit'))->assertStatus(419);

        $this->assertGuest();
    }

    // ===== 6-10. Privilèges « _tout » bornés à ce qu'on peut consulter =====

    public function test_modifier_tout_et_transferer_tout_ne_depassent_pas_ce_quon_peut_consulter(): void
    {
        $agent = $this->utilisateur('Agent', [], ['courriers.modifier_tout', 'courriers.transferer_tout']);
        $collegue = $this->utilisateur('Agent');
        $autreService = $this->courrier($collegue, ['objet' => 'Contentieux Direction Juridique']);
        $sien = $this->courrier($agent);

        $this->assertFalse($agent->can('view', $autreService));
        $this->assertFalse($agent->can('update', $autreService));
        $this->assertFalse($agent->can('transferer', $autreService));
        $this->actingAs($agent)->get(route('courriers.modifier', $autreService->id))->assertForbidden();

        // Ses propres courriers restent modifiables et transférables.
        $this->assertTrue($agent->can('update', $sien));
        $this->assertTrue($agent->can('transferer', $sien));

        // Qui voit tout garde tout.
        $this->assertTrue($this->utilisateur('Administrateur')->can('update', $autreService));
    }

    // ===== 10. Moindre privilège : changement d'email =====

    private function rattache(User $user): User
    {
        $service = Service::factory()->create();
        $departement = OrganizationUnit::factory()->create(['type' => OrganizationUnit::TYPE_DEPARTMENT, 'parent_id' => null, 'service_id' => $service->id]);
        $user->update(['service_id' => $service->id]);
        $user->organizationUnits()->attach($departement->id, ['is_primary' => true]);

        return $user->fresh();
    }

    public function test_sans_privileges_gerer_on_ne_change_pas_lemail_dun_compte_plus_puissant(): void
    {
        $gestionnaire = $this->utilisateur('Agent', [], ['utilisateurs.gerer']);
        // Comme sur la vraie base : le Directeur voit tous les courriers.
        $directeur = $this->rattache($this->utilisateur('Directeur', ['email' => 'directeur@nsia.test'], ['courriers.voir_tout']));
        $this->actingAs($gestionnaire);

        Livewire::test(UserList::class)
            ->call('ouvrirEdition', $directeur->id)
            ->set('editionEmail', 'pirate@exemple.test')
            ->call('enregistrerEdition')
            ->assertHasErrors('editionEmail');

        $this->assertSame('directeur@nsia.test', $directeur->fresh()->email);

        // Le reste de la fiche reste délégable.
        Livewire::test(UserList::class)
            ->call('ouvrirEdition', $directeur->id)
            ->set('editionTelephone', '+237 6 99 00 11 22')
            ->call('enregistrerEdition')
            ->assertHasNoErrors();

        $this->assertSame('+237 6 99 00 11 22', $directeur->fresh()->telephone);
    }

    public function test_lemail_dun_compte_aux_droits_inclus_dans_les_siens_reste_modifiable(): void
    {
        $gestionnaire = $this->utilisateur('Agent', [], ['utilisateurs.gerer']);
        $agent = $this->rattache($this->utilisateur('Agent'));
        $this->actingAs($gestionnaire);

        Livewire::test(UserList::class)
            ->call('ouvrirEdition', $agent->id)
            ->set('editionEmail', 'accueil.nouveau@nsia.test')
            ->call('enregistrerEdition')
            ->assertHasNoErrors();

        $this->assertSame('accueil.nouveau@nsia.test', $agent->fresh()->email);
    }

    // ===== 9. IDOR : actions de conservation =====

    public function test_la_conservation_ne_vise_que_des_archives_quel_que_soit_lidentifiant_poste(): void
    {
        $this->actingAs($this->utilisateur('Collaborateur', [], ['administration.audit', 'archives.gerer_conservation']));
        $enCours = $this->courrier(null, ['objet' => 'Plan social confidentiel', 'confidentialite' => 5, 'statut' => 'en_traitement']);
        $archive = $this->courrier(null, ['objet' => 'Contrat archivé', 'statut' => 'archive']);

        Livewire::test(SecuriteAudit::class)->set('onglet', 'conservation')
            ->call('ouvrirAction', $enCours->id, 'geler')
            ->assertNotFound();

        // Identifiant forcé directement, sans passer par ouvrirAction().
        Livewire::test(SecuriteAudit::class)->set('onglet', 'conservation')
            ->set('courrierActionId', $enCours->id)
            ->set('actionConservation', 'geler')
            ->assertDontSee('Plan social confidentiel')
            ->set('motif', 'Litige en cours')
            ->call('executerAction')
            ->assertNotFound();

        $this->assertFalse((bool) $enCours->fresh()->gel_juridique);

        Livewire::test(SecuriteAudit::class)->set('onglet', 'conservation')
            ->call('ouvrirAction', $archive->id, 'geler')
            ->assertSee('Contrat archivé')
            ->set('motif', 'Litige en cours')
            ->call('executerAction')
            ->assertHasNoErrors();

        $this->assertTrue((bool) $archive->fresh()->gel_juridique);
    }
}
