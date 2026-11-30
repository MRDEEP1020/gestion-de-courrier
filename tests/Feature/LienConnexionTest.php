<?php

namespace Tests\Feature;

use App\Livewire\Backend\Dashboard;
use App\Livewire\Backend\ShowCourrier;
use App\Models\Courrier;
use App\Models\Profil;
use App\Models\User;
use App\Notifications\CourrierNotification;
use App\Services\AccesRestreint;
use App\Services\LienConnexion;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// Demande du 2026-11-25 : le lien d'un e-mail de courrier, ouvert sans être connecté, ne donne PAS accès au compte :
// seulement à la fiche de ce courrier, avec les actions du circuit (accepter / refuser, remise et signature de
// l'original, transmission, affectation). Tout le reste de GEC demande la connexion habituelle.
class LienConnexionTest extends TestCase
{
    use RefreshDatabase;

    private function courrier(string $reference = 'GEC-2026-050'): Courrier
    {
        return Courrier::create([
            'numero_reference' => $reference, 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'Offre de services', 'type_document' => 'Lettre', 'mode_reception' => 'email',
        ]);
    }

    private function administrateur(string $nom = 'Responsable DI'): User
    {
        return User::factory()->create(['name' => $nom, 'profil_id' => Profil::firstOrCreate(['nom' => 'Administrateur'])->id]);
    }

    public function test_sans_etre_connecte_le_lien_de_l_e_mail_ouvre_un_acces_limite_au_seul_courrier(): void
    {
        $user = $this->administrateur();
        $courrier = $this->courrier();

        $lien = (new CourrierNotification($courrier, 'transfert'))->toMail($user)->actionUrl;
        $this->assertStringContainsString("/acces/{$user->id}/{$courrier->id}", $lien);
        $this->assertStringContainsString('signature=', $lien);

        $this->get($lien)->assertRedirect('/courriers/'.$courrier->id);
        $this->assertAuthenticatedAs($user);
        $this->assertSame($courrier->id, session(AccesRestreint::CLE.'.courrier_id'));
    }

    public function test_la_fiche_s_ouvre_sans_menu_ni_navigation_vers_le_reste_de_gec(): void
    {
        $user = $this->administrateur();
        $courrier = $this->courrier();
        $this->get(LienConnexion::pourCourrier($user, $courrier));

        $this->get('/courriers/'.$courrier->id)
            ->assertOk()
            ->assertSee('Accès limité à ce courrier')
            ->assertSee('Se connecter à GEC')
            ->assertDontSee('Retour à la liste')
            ->assertDontSee('Actions rapides')
            ->assertDontSee(route('courriers.rechercher'), false);
    }

    public function test_aucune_autre_page_de_gec_ne_s_ouvre_en_acces_limite(): void
    {
        $user = $this->administrateur();
        $courrier = $this->courrier();
        $autre = $this->courrier('GEC-2026-051');
        $this->get(LienConnexion::pourCourrier($user, $courrier));

        foreach (['/dashboard', '/courriers/rechercher', '/courriers/'.$autre->id, '/admin/utilisateurs', '/settings/profile', '/notifications'] as $page) {
            $this->get($page)->assertRedirect(route('courriers.show', $courrier->id));
        }

        $this->getJson('/dashboard')->assertForbidden();
    }

    // Côté serveur, pas seulement à l'écran : seules les actions du circuit passent.
    public function test_seules_les_actions_du_circuit_sont_permises(): void
    {
        $user = $this->administrateur();
        $courrier = $this->courrier();
        $this->actingAs($user);
        AccesRestreint::ouvrir($courrier->id);

        $fiche = Livewire::test(ShowCourrier::class, ['courrierId' => $courrier->id]);

        $fiche->call('$refresh')->assertOk();
        foreach (['commenter', 'ouvrirClassement', 'emettreDecharge', 'soumettrePourValidation', 'rejeter'] as $methode) {
            Livewire::test(ShowCourrier::class, ['courrierId' => $courrier->id])->call($methode)->assertForbidden();
        }

        $this->assertContains('accepterTransfert', AccesRestreint::ACTIONS);
        $this->assertContains('signerReceptionOriginal', AccesRestreint::ACTIONS);
        $this->assertContains('affecter', AccesRestreint::ACTIONS);
    }

    public function test_aucun_autre_courrier_ni_autre_composant_ne_repond_en_acces_limite(): void
    {
        $user = $this->administrateur();
        $courrier = $this->courrier();
        $autre = $this->courrier('GEC-2026-051');
        $this->actingAs($user);
        AccesRestreint::ouvrir($courrier->id);

        Livewire::test(ShowCourrier::class, ['courrierId' => $autre->id])->call('$refresh')->assertForbidden();
        Livewire::test(Dashboard::class)->call('$refresh')->assertForbidden();
    }

    public function test_se_connecter_a_gec_quitte_l_acces_limite_puis_ramene_au_courrier(): void
    {
        $user = $this->administrateur();
        $courrier = $this->courrier();
        $this->get(LienConnexion::pourCourrier($user, $courrier));

        $this->post(route('acces.quitter'))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame(route('courriers.show', $courrier->id), session('url.intended'));
    }

    public function test_une_connexion_normale_leve_l_acces_limite(): void
    {
        $user = $this->administrateur();
        $courrier = $this->courrier();
        $this->get(LienConnexion::pourCourrier($user, $courrier));

        event(new Login('web', $user, false));

        $this->assertFalse(AccesRestreint::actif());
    }

    public function test_deja_connecte_normalement_le_lien_ouvre_la_fiche_avec_tout_gec(): void
    {
        $user = $this->administrateur();
        $courrier = $this->courrier();

        $this->actingAs($user)->get(LienConnexion::pourCourrier($user, $courrier, 'historique'))
            // Le repère « depuis=lien » laisse le nouvel onglet passer le courrier à l'onglet GEC déjà ouvert.
            ->assertRedirect('/courriers/'.$courrier->id.'?onglet=historique&depuis=lien');
        $this->assertFalse(AccesRestreint::actif());
    }

    public function test_un_lien_modifie_ou_expire_mene_a_la_connexion_puis_a_la_fiche(): void
    {
        $user = $this->administrateur();
        $courrier = $this->courrier();
        $autre = $this->courrier('GEC-2026-051');
        $lien = LienConnexion::pourCourrier($user, $courrier);

        $this->get(str_replace("/{$courrier->id}?", "/{$autre->id}?", $lien))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(route('courriers.show', $autre->id), session('url.intended'));

        $this->travel(LienConnexion::DUREE_HEURES + 1)->hours();
        $this->get($lien)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_un_compte_desactive_ne_peut_pas_utiliser_le_lien(): void
    {
        $user = User::factory()->create(['actif' => false]);

        $this->get(LienConnexion::pourCourrier($user, $this->courrier()))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    // Poste partagé : une autre personne est connectée sur le navigateur ; on demande avant de changer de compte.
    public function test_sur_un_poste_partage_on_demande_avant_de_changer_de_compte(): void
    {
        $destinataire = $this->administrateur('Responsable DI');
        $autre = User::factory()->create(['name' => 'Agent Test']);
        $courrier = $this->courrier();
        $lien = LienConnexion::pourCourrier($destinataire, $courrier);

        $this->actingAs($autre)->get($lien)
            ->assertOk()
            ->assertSee('Ce lien est destiné à Responsable DI')
            ->assertSee('Rester connecté en tant que Agent Test');
        $this->assertAuthenticatedAs($autre);

        $this->post($lien)->assertRedirect('/courriers/'.$courrier->id);
        $this->assertAuthenticatedAs($destinataire);
        $this->assertTrue(AccesRestreint::actif());
    }
}
