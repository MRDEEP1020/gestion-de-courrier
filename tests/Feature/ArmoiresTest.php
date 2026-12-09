<?php

namespace Tests\Feature;

use App\Livewire\Backend\Armoires;
use App\Models\Armoire;
use App\Models\Courrier;
use App\Models\DossierClassement;
use App\Models\Profil;
use App\Models\User;
use Database\Seeders\PrivilegeSeeder;
use Database\Seeders\ProfilSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// Demande du 2026-12-02 (photos des armoires du bureau) : retrouver un dossier par son armoire et son étagère.
class ArmoiresTest extends TestCase
{
    use RefreshDatabase;

    private function personne(string $profil = 'Administrateur'): User
    {
        $this->seed([ProfilSeeder::class, PrivilegeSeeder::class]);

        return User::factory()->create(['profil_id' => Profil::where('nom', $profil)->value('id'), 'niveau_confidentialite' => 5]);
    }

    public function test_creer_une_armoire_ranger_un_dossier_et_le_retrouver(): void
    {
        $moi = $this->personne();
        $dossier = DossierClassement::create(['nom' => 'Santé 2026', 'cree_par_id' => $moi->id]);
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-2026-700', 'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'Remboursement Belgocam',
            'type_document' => 'Lettre', 'mode_reception' => 'email', 'confidentialite' => 1, 'dossier_classement_id' => $dossier->id,
        ]);
        $this->actingAs($moi);

        $page = Livewire::test(Armoires::class)
            ->call('ouvrirArmoire')->set('nom', 'Armoire A')->set('salle', 'Salle des archives')->set('nombreEtageres', '4')
            ->call('enregistrerArmoire')->assertHasNoErrors();
        $armoire = Armoire::firstOrFail();

        $page->call('ouvrirRangement', $armoire->id, 2)->set('dossierARangerId', $dossier->id)->set('support', 'suspendu')
            ->call('ranger')->assertHasNoErrors();

        $this->assertSame('Armoire A (Salle des archives) · Étagère 2 · n° 1 · Dossier suspendu', $dossier->fresh()->emplacement());
        $this->assertDatabaseHas('dossier_classement_historiques', ['dossier_classement_id' => $dossier->id, 'action' => 'rangement']);

        // Retrouvé par le courrier qu'il contient, puis ouvert avec ses fichiers.
        $page->set('recherche', 'Belgocam')->assertSee('Santé 2026')->assertSee('Étagère 2')
            ->call('choisir', $dossier->id)->assertSee('GEC-2026-700')->assertSee(route('courriers.show', $courrier->id));

        $this->get(route('armoires.index'))->assertOk()->assertSee('Armoire A');
    }

    public function test_un_collaborateur_cree_son_armoire_a_partir_de_la_localisation_deja_saisie(): void
    {
        $moi = $this->personne('Collaborateur');
        $dossier = DossierClassement::create(['nom' => 'Offre Promotionnel', 'cree_par_id' => $moi->id, 'reference_localisation_physique' => 'Armoire A Etage 1']);
        $this->actingAs($moi);

        $page = Livewire::test(Armoires::class)->assertSee('Créer Armoire A et ranger')->call('creerDepuisLocalisation', 'Armoire A');

        $armoire = Armoire::firstOrFail();
        $this->assertSame(['Armoire A', $moi->id], [$armoire->nom, $armoire->cree_par_id]);
        $this->assertSame([$armoire->id, 1], [$dossier->fresh()->armoire_id, $dossier->fresh()->etagere]);

        // Un nouveau dossier se crée directement sur une étagère.
        $page->call('ouvrirRangement', $armoire->id, 3)->set('nouveauDossier', 'Contrats 2026')->call('ranger')->assertHasNoErrors();
        $this->assertDatabaseHas('dossiers_classement', ['nom' => 'Contrats 2026', 'armoire_id' => $armoire->id, 'etagere' => 3, 'cree_par_id' => $moi->id]);

        // Ou depuis le dossier affiché à droite.
        $page->call('retirer', $dossier->id)->call('choisir', $dossier->id)->set('armoireChoisie', (string) $armoire->id)->set('etagereChoisie', '2')
            ->call('rangerSelection')->assertHasNoErrors();
        $this->assertSame(2, $dossier->fresh()->etagere);

        // Pas de suppression quand un collègue y a rangé un dossier.
        $collegue = User::factory()->create(['profil_id' => $moi->profil_id]);
        DossierClassement::create(['nom' => 'Du collègue', 'cree_par_id' => $collegue->id, 'armoire_id' => $armoire->id, 'etagere' => 4]);
        Livewire::test(Armoires::class)->call('supprimerArmoire', $armoire->id);
        $this->assertDatabaseHas('armoires', ['id' => $armoire->id]);
    }

    public function test_la_liste_ouvre_une_seule_armoire_a_la_fois(): void
    {
        $moi = $this->personne();
        $a = Armoire::create(['nom' => 'Armoire A', 'nombre_etageres' => 2, 'utilisateur_id' => $moi->id]);
        $b = Armoire::create(['nom' => 'Armoire B', 'nombre_etageres' => 2, 'utilisateur_id' => $moi->id]);
        DossierClassement::create(['nom' => 'Pochette alpha', 'cree_par_id' => $moi->id, 'armoire_id' => $a->id, 'etagere' => 1]);
        $deB = DossierClassement::create(['nom' => 'Pochette beta', 'cree_par_id' => $moi->id, 'armoire_id' => $b->id, 'etagere' => 1]);
        $this->actingAs($moi);

        Livewire::test(Armoires::class)
            ->assertSee('Armoire B')->assertSee('Pochette alpha')->assertDontSee('Pochette beta')
            ->call('ouvrir', $b->id)->assertSee('Pochette beta')->assertDontSee('Pochette alpha')
            ->call('ouvrir', $a->id)->call('choisir', $deB->id)->assertSet('ouverte', $b->id);
    }

    public function test_armoire_avec_separation_ou_large(): void
    {
        $moi = $this->personne();
        $dossier = DossierClassement::create(['nom' => 'Courtage', 'cree_par_id' => $moi->id]);
        $this->actingAs($moi);

        $page = Livewire::test(Armoires::class)->call('ouvrirArmoire')->set('nom', 'Armoire large')->set('nombreEtageres', '2')->set('nombreColonnes', '2')
            ->call('enregistrerArmoire')->assertHasNoErrors();
        $armoire = Armoire::firstOrFail();

        $page->call('ouvrirRangement', $armoire->id, 1, 2)->assertSee('côté droit')->set('dossierARangerId', $dossier->id)->call('ranger')->assertHasNoErrors();
        $this->assertSame('Armoire large · Étagère 1, côté droit · n° 1 · Classeur', $dossier->fresh()->emplacement());

        // Un compartiment inexistant est refusé ; supprimer le compartiment renvoie le dossier « à ranger ».
        $page->call('ouvrirRangement', $armoire->id, 1, 3)->set('dossierARangerId', $dossier->id)->call('ranger')->assertStatus(422);
        Livewire::test(Armoires::class)->call('ouvrirArmoire', $armoire->id)->set('nombreColonnes', '1')->call('enregistrerArmoire');
        $this->assertNull($dossier->fresh()->armoire_id);
    }

    public function test_les_classeurs_prennent_la_couleur_choisie(): void
    {
        $moi = $this->personne();
        $armoire = Armoire::create(['nom' => 'D', 'nombre_etageres' => 2, 'utilisateur_id' => $moi->id]);
        $this->actingAs($moi);

        $page = Livewire::test(Armoires::class)->call('ouvrirRangement', $armoire->id, 1)
            ->set('nouveauDossier', 'Contentieux')->set('couleur', 'rouge')->call('ranger')->assertHasNoErrors();
        $dossier = DossierClassement::where('nom', 'Contentieux')->firstOrFail();
        $this->assertSame('rouge', $dossier->couleur);
        $page->assertSee('bg-red-600');

        $page->call('choisir', $dossier->id)->call('colorer', 'vert')->assertSee('bg-emerald-600');
        $this->assertSame('vert', $dossier->fresh()->couleur);
        $page->call('colorer', 'arc-en-ciel')->assertStatus(422);

        // Sans choix, une boîte reste couleur carton.
        $this->assertSame('kraft', (new DossierClassement(['support' => 'boite']))->couleurAffichee());
    }

    // Demande du 2026-12-03 (« the order of the dossier is not well class or number ») : ordre naturel des noms.
    public function test_les_noms_se_trient_dans_l_ordre_naturel(): void
    {
        $noms = ['Facture 11/11/2026', 'Facture 02/10/2026', 'Facture 01/12/2026', 'Facture', 'Classeur 10', 'Classeur 2', 'Écoles'];
        $tries = collect($noms)->sortBy(fn ($nom) => DossierClassement::cleTri($nom))->values()->all();

        $this->assertSame(['Classeur 2', 'Classeur 10', 'Écoles', 'Facture', 'Facture 02/10/2026', 'Facture 11/11/2026', 'Facture 01/12/2026'], $tries);
    }

    public function test_chaque_dossier_a_un_numero_de_place_sur_son_etagere(): void
    {
        $moi = $this->personne();
        $armoire = Armoire::create(['nom' => 'Armoire D', 'nombre_etageres' => 2, 'utilisateur_id' => $moi->id]);
        $this->actingAs($moi);

        // Rangés dans cet ordre : chacun se met au bout, à droite.
        $page = Livewire::test(Armoires::class);
        foreach (['Facture 12/11/2026', 'Facture 02/10/2026', 'Facture 01/12/2026'] as $nom) {
            $page->call('ouvrirRangement', $armoire->id, 1)->set('nouveauDossier', $nom)->call('ranger')->assertHasNoErrors();
        }
        $rang = fn (string $nom) => DossierClassement::where('nom', $nom)->value('rang');
        $this->assertSame([1, 2, 3], [$rang('Facture 12/11/2026'), $rang('Facture 02/10/2026'), $rang('Facture 01/12/2026')]);
        $this->assertStringContainsString('n° 2', DossierClassement::where('nom', 'Facture 02/10/2026')->first()->emplacement());

        // Le 02/10 passe une place à gauche, devant le 12/11.
        $octobre = DossierClassement::where('nom', 'Facture 02/10/2026')->first();
        $page->call('choisir', $octobre->id)->assertSee('Place n° 2 sur 3')->assertSee('Une place plus à gauche')->call('deplacer', -1);
        $this->assertSame([1, 2], [$rang('Facture 02/10/2026'), $rang('Facture 12/11/2026')]);
        // Déjà tout à gauche : rien ne bouge.
        $page->call('deplacer', -1);
        $this->assertSame(1, $rang('Facture 02/10/2026'));

        // Retiré de l'étagère : les autres se resserrent, sans trou.
        $page->call('retirer', DossierClassement::where('nom', 'Facture 12/11/2026')->value('id'));
        $this->assertSame([1, 2], [$rang('Facture 02/10/2026'), $rang('Facture 01/12/2026')]);
        $this->assertNull($rang('Facture 12/11/2026'));

        // L'armoire s'affiche dans l'ordre des places.
        $ids = DossierClassement::whereIn('nom', ['Facture 02/10/2026', 'Facture 01/12/2026'])->orderBy('rang')->pluck('id');
        $page->call('fermer')->assertSeeHtmlInOrder(["wire:key=\"objet-{$ids[0]}\"", "wire:key=\"objet-{$ids[1]}\""]);

        // Un nom sans date reste devant les mêmes noms datés.
        $tries = DossierClassement::trierParNom(collect([
            new DossierClassement(['nom' => 'Facture 02/10/2026']), new DossierClassement(['nom' => 'Facture']),
        ]))->pluck('nom')->all();
        $this->assertSame(['Facture', 'Facture 02/10/2026'], $tries);
    }

    // Demande du 2026-12-03 : chaque armoire appartient à une personne, qui seule la voit.
    public function test_chacun_ne_voit_et_ne_range_que_dans_ses_armoires(): void
    {
        $alice = $this->personne('Collaborateur');
        $bob = User::factory()->create(['profil_id' => $alice->profil_id, 'niveau_confidentialite' => 5]);
        $deAlice = Armoire::create(['nom' => 'Armoire d\'Alice', 'nombre_etageres' => 2, 'utilisateur_id' => $alice->id, 'cree_par_id' => $alice->id]);

        $this->actingAs($bob);
        $page = Livewire::test(Armoires::class)->assertDontSee('Armoire d&#039;Alice', false);
        $page->call('ouvrir', $deAlice->id)->assertNotFound();
        Livewire::test(Armoires::class)->call('ouvrirRangement', $deAlice->id, 1)->set('nouveauDossier', 'Intrus')->call('ranger')->assertNotFound();
        $this->assertDatabaseMissing('dossiers_classement', ['nom' => 'Intrus', 'armoire_id' => $deAlice->id]);
        // Sans le droit de gérer tous les dossiers, impossible d'afficher les armoires d'un autre.
        Livewire::test(Armoires::class)->set('personne', $alice->id)->assertForbidden();

        // Bob crée la sienne, qui ne se mélange pas à celle d'Alice.
        Livewire::test(Armoires::class)->call('ouvrirArmoire')->set('nom', 'Armoire de Bob')->set('nombreEtageres', '3')->call('enregistrerArmoire')->assertHasNoErrors();
        $this->assertDatabaseHas('armoires', ['nom' => 'Armoire de Bob', 'utilisateur_id' => $bob->id]);

        $this->actingAs($alice);
        Livewire::test(Armoires::class)->assertSee('Armoire d&#039;Alice', false)->assertDontSee('Armoire de Bob');

        // L'administrateur affiche les armoires d'Alice et lui en crée une.
        $admin = User::factory()->create(['profil_id' => Profil::where('nom', 'Administrateur')->value('id'), 'niveau_confidentialite' => 5]);
        $this->actingAs($admin);
        Livewire::test(Armoires::class)->assertDontSee('Armoire d&#039;Alice', false)
            ->set('personne', $alice->id)->assertSee('Armoire d&#039;Alice', false)->assertDontSee('Armoire de Bob')
            ->call('ouvrirArmoire')->set('nom', 'Armoire du couloir')->set('nombreEtageres', '4')->call('enregistrerArmoire')->assertHasNoErrors();
        $this->assertDatabaseHas('armoires', ['nom' => 'Armoire du couloir', 'utilisateur_id' => $alice->id, 'cree_par_id' => $admin->id]);
    }

    public function test_retirer_des_etageres_ou_supprimer_une_armoire_garde_les_dossiers(): void
    {
        $moi = $this->personne();
        $armoire = Armoire::create(['nom' => 'B', 'nombre_etageres' => 5, 'utilisateur_id' => $moi->id]);
        $dossier = DossierClassement::create(['nom' => 'Contrats', 'cree_par_id' => $moi->id, 'armoire_id' => $armoire->id, 'etagere' => 5]);
        $this->actingAs($moi);

        Livewire::test(Armoires::class)->call('ouvrirArmoire', $armoire->id)->set('nombreEtageres', '3')->call('enregistrerArmoire');
        $this->assertNull($dossier->fresh()->armoire_id);

        $dossier->update(['armoire_id' => $armoire->id, 'etagere' => 1]);
        Livewire::test(Armoires::class)->call('supprimerArmoire', $armoire->id);
        $this->assertNull($dossier->fresh()->armoire_id);
        $this->assertNull($dossier->fresh()->deleted_at);
    }

    public function test_le_nom_d_un_dossier_sans_acces_reste_cache_et_rien_n_est_modifiable(): void
    {
        $proprietaire = $this->personne();
        $armoire = Armoire::create(['nom' => 'Armoire Direction', 'nombre_etageres' => 2, 'utilisateur_id' => $proprietaire->id]);
        $secret = DossierClassement::create(['nom' => 'Dossier Direction secret', 'cree_par_id' => $proprietaire->id, 'armoire_id' => $armoire->id, 'etagere' => 1]);

        $agent = User::factory()->create(['profil_id' => Profil::where('nom', 'Agent')->value('id')]);
        $this->actingAs($agent);

        Livewire::test(Armoires::class)
            ->assertDontSee('Armoire Direction')->assertDontSee('Dossier Direction secret')
            ->set('recherche', 'secret')->assertDontSee('Dossier Direction secret')
            ->set('dossierId', $secret->id)->assertDontSee('Dossier Direction secret')
            ->call('choisir', $secret->id)->assertForbidden();

        Livewire::test(Armoires::class)->call('ouvrirArmoire')->assertForbidden();
        // L'armoire d'un autre n'existe même pas pour lui.
        Livewire::test(Armoires::class)->call('supprimerArmoire', $armoire->id)->assertNotFound();
        Livewire::test(Armoires::class)->call('retirer', $secret->id)->assertForbidden();
        $this->assertSame($armoire->id, $secret->fresh()->armoire_id);
    }
}
