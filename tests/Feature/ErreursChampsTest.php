<?php

namespace Tests\Feature;

use App\Livewire\Backend\RegistrationForm;
use App\Models\Profil;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// Chaque champ invalide affiche son propre message, sous lui ; les champs « * » bloquent le passage d'étape.
class ErreursChampsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['profil_id' => Profil::where('nom', 'Administrateur')->value('id')]);
    }

    public function test_etape_informations_signale_chaque_champ(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(RegistrationForm::class)
            ->set('form.objet', '')
            ->set('form.type_document', '')
            ->call('validerEtapeInformations')
            ->assertReturned(false)
            ->assertHasErrors(['form.objet', 'form.type_document', ...array_map(fn ($c) => 'form.'.$c, RegistrationForm::OBLIGATOIRES_ETAPE_INFORMATIONS)])
            ->assertSee('Le champ organisation est obligatoire.')
            // Demande du 2026-12-04 : nom, e-mail, téléphone, RC et NIU de l'expéditeur facultatifs.
            ->assertHasNoErrors(['form.expediteur_nom', 'form.expediteur_email', 'form.expediteur_telephone', 'form.expediteur_rc', 'form.expediteur_niu'])
            ->assertDontSee('Le champ e-mail de l\'expéditeur est obligatoire.');
    }

    public function test_etape_informations_passe_quand_tout_est_rempli(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(RegistrationForm::class)
            ->set('form.date_mouvement', now()->toDateString())
            ->set('form.objet', 'Offre de services')
            ->set('form.type_document', 'Lettre')
            ->set('form.expediteur_nom', 'Jean Dupont')
            ->set('form.expediteur_organisation', 'FORMAVISION')
            ->set('form.expediteur_telephone', '222 20 09 11')
            ->set('form.expediteur_email', 'contact@exemple.cm')
            ->set('form.expediteur_rc', 'RC/YAO/2007/B/4014')
            ->set('form.expediteur_niu', 'M0123456789')
            ->set('form.destinataire', 'Monsieur le Directeur Général')
            ->call('validerEtapeInformations')
            ->assertReturned(true)
            ->assertHasNoErrors();
    }
}
