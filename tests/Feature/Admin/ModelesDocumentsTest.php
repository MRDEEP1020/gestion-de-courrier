<?php

namespace Tests\Feature\Admin;

use App\Livewire\Backend\ParametreSysteme;
use App\Models\Courrier;
use App\Models\Parametre;
use App\Models\Profil;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// Demande du 2026-11-26 : un onglet Paramètres › « Modèles de documents » pour modifier les textes des PDF
// (accusé de réception, rapports), comme la décharge a déjà son modèle.
class ModelesDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => 'Administrateur'])->id]);
    }

    public function test_les_textes_par_defaut_s_appliquent_tant_qu_ils_ne_sont_pas_modifies(): void
    {
        $this->assertSame('GEC - Accusé de réception (courrier confidentiel)', Parametre::texteDocument('accuse_reception', 'titre'));
        $this->assertSame('Confidentiel - Niveau 3', Parametre::texteDocument('accuse_reception', 'mention', ['niveau' => 3]));
        $this->assertStringStartsWith('GEC · Liste · ', Parametre::texteDocument('rapport', 'pied', ['titre' => 'Liste']));
    }

    public function test_l_administrateur_modifie_un_modele_et_le_pdf_l_utilise(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(ParametreSysteme::class)
            ->assertSee('Modèles de documents')->assertSee('Accusé de réception (courrier confidentiel)')
            ->call('ouvrirModeleDocument', 'accuse_reception')
            ->assertSet('modeleEdite', 'accuse_reception')
            ->set('modelesDocuments.accuse_reception.titre', 'NSIA - Fiche d\'enregistrement')
            ->call('enregistrerModeleDocument')
            ->assertHasNoErrors();

        $this->assertSame('NSIA - Fiche d\'enregistrement', Parametre::texteDocument('accuse_reception', 'titre'));
        // Le pied, non modifié, garde son texte par défaut.
        $this->assertStringContainsString('GEC Nsia Assurances', Parametre::texteDocument('accuse_reception', 'pied'));

        $courrier = Courrier::create(['numero_reference' => 'GEC-2026-950', 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'Objet', 'type_document' => 'Lettre', 'mode_reception' => 'email']);
        $html = view('pdf.accuse-reception', ['courrier' => $courrier, 'auteur' => $this->admin()])->render();
        $this->assertStringContainsString('NSIA - Fiche d&#039;enregistrement', $html);

        // Un champ vidé retrouve le texte d'origine.
        Livewire::test(ParametreSysteme::class)->call('ouvrirModeleDocument', 'accuse_reception')
            ->call('retablirModeleDocument')->call('enregistrerModeleDocument');
        $this->assertSame('GEC - Accusé de réception (courrier confidentiel)', Parametre::texteDocument('accuse_reception', 'titre'));
    }

    public function test_les_limites_de_longueur_et_les_droits_sont_respectes(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(ParametreSysteme::class)->call('ouvrirModeleDocument', 'rapport')
            ->set('modelesDocuments.rapport.marque', str_repeat('x', 200))
            ->call('enregistrerModeleDocument')->assertHasErrors('modelesDocuments.rapport.marque');
        Livewire::test(ParametreSysteme::class)->call('ouvrirModeleDocument', 'inconnu')->assertNotFound();

        $this->actingAs(User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => 'Agent'])->id]));
        Livewire::test(ParametreSysteme::class)->assertForbidden();
    }
}
