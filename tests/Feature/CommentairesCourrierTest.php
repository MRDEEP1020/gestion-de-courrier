<?php

namespace Tests\Feature;

use App\Livewire\Backend\ShowCourrier;
use App\Models\Courrier;
use App\Models\CourrierCommentaire;
use App\Models\Profil;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

// (« le tab commentaire ») — fil de commentaires de la fiche courrier.
class CommentairesCourrierTest extends TestCase
{
    use RefreshDatabase;

    private function courrierEnValidation(User $responsable): Courrier
    {
        return Courrier::create([
            'numero_reference' => 'GEC-2026-'.random_int(100000, 999999),
            'sens' => 'entrant', 'date_mouvement' => now(), 'objet' => 'Courrier',
            'type_document' => 'Lettre', 'mode_reception' => 'email',
            'service_id' => Service::factory()->create(['responsable_id' => $responsable->id])->id,
            'statut' => 'en_validation',
        ]);
    }

    public function test_on_commente_et_le_commentaire_apparait(): void
    {
        $responsable = User::factory()->create(['profil_id' => Profil::where('nom', 'Responsable de service')->firstOrFail()->id]);
        $courrier = $this->courrierEnValidation($responsable);
        $this->actingAs($responsable);

        Livewire::test(ShowCourrier::class, ['courrierId' => $courrier->id])
            ->set('nouveauCommentaire', 'Pièce manquante, à compléter.')
            ->call('commenter')
            ->assertHasNoErrors()
            ->assertSet('nouveauCommentaire', '')
            ->assertSee('Pièce manquante, à compléter.');

        $this->assertSame(1, CourrierCommentaire::where('courrier_id', $courrier->id)->where('user_id', $responsable->id)->count());
    }

    public function test_un_commentaire_vide_ou_trop_long_est_refuse(): void
    {
        $responsable = User::factory()->create(['profil_id' => Profil::where('nom', 'Responsable de service')->firstOrFail()->id]);
        $courrier = $this->courrierEnValidation($responsable);
        $this->actingAs($responsable);

        Livewire::test(ShowCourrier::class, ['courrierId' => $courrier->id])
            ->set('nouveauCommentaire', '   ')->call('commenter')->assertHasErrors('nouveauCommentaire')
            ->set('nouveauCommentaire', str_repeat('a', 2001))->call('commenter')->assertHasErrors('nouveauCommentaire');

        $this->assertSame(0, CourrierCommentaire::count());
    }

    public function test_les_autres_participants_sont_notifies(): void
    {
        $profil = Profil::where('nom', 'Responsable de service')->firstOrFail();
        $premier = User::factory()->create(['profil_id' => $profil->id]);
        $courrier = $this->courrierEnValidation($premier);
        CourrierCommentaire::create(['courrier_id' => $courrier->id, 'user_id' => $premier->id, 'contenu' => 'Bonjour']);

        $admin = User::factory()->create(['profil_id' => Profil::where('nom', 'Administrateur')->firstOrFail()->id]);
        $this->actingAs($admin);

        Livewire::test(ShowCourrier::class, ['courrierId' => $courrier->id])
            ->set('nouveauCommentaire', 'Merci, je regarde.')->call('commenter');

        $this->assertSame(1, $premier->notifications()->count());
        $this->assertSame(0, $admin->notifications()->count());
    }

    // (« les commentaires ne sont pas sécurisés ») : lire la fiche
    // ne suffit pas, il faut être participant du courrier.
    public function test_un_simple_lecteur_de_la_fiche_ne_voit_ni_nautorise_les_commentaires(): void
    {
        $responsable = User::factory()->create(['profil_id' => Profil::where('nom', 'Responsable de service')->firstOrFail()->id]);
        $courrier = $this->courrierEnValidation($responsable);
        CourrierCommentaire::create(['courrier_id' => $courrier->id, 'user_id' => $responsable->id, 'contenu' => 'Note confidentielle interne']);

        $lecteur = User::factory()->create(['profil_id' => Profil::where('nom', 'Collaborateur')->firstOrFail()->id]);
        \App\Models\Privilege::firstOrCreate(['cle' => 'courriers.voir_tout'], ['nom' => 'Voir tout', 'type' => 'lecture'])
            ->profils()->syncWithoutDetaching([$lecteur->profil_id]);
        $this->actingAs(User::find($lecteur->id));

        Livewire::test(ShowCourrier::class, ['courrierId' => $courrier->id])
            ->assertDontSee('Note confidentielle interne')
            ->set('nouveauCommentaire', 'Intrus')
            ->call('commenter')
            ->assertForbidden();

        $this->assertSame(1, CourrierCommentaire::count());
    }
}
