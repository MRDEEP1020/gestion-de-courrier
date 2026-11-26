<?php

namespace Tests\Feature;

use App\Livewire\Backend\EditForm;
use App\Livewire\Settings\Profile;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\Profil;
use App\Models\Service;
use App\Models\User;
use App\Services\SauvegardeLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

// catégorie ATTAQUES :
// injection d'arguments qpdf, service d'un entrant forcé par une requête
// forgée, clickjacking, redirection ouverte.
class SecuriteAttaquesTest extends TestCase
{
    use RefreshDatabase;

    private function utilisateur(string $profil, array $attributs = []): User
    {
        return User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => $profil])->id, ...$attributs]);
    }

    // ===== 17. Injection de commande (arguments qpdf) =====

    public function test_un_mot_de_passe_de_sauvegarde_avec_retour_a_la_ligne_est_refuse(): void
    {
        $user = $this->utilisateur('Collaborateur', ['password' => 'connexion-123']);
        $this->actingAs($user);
        $injecte = "sauvegarde-456\n--add-attachment\nC:/gecs/.env";

        Livewire::test(Profile::class)
            ->set('motDePasseActuel', 'connexion-123')
            ->set('motDePasseSauvegarde', $injecte)
            ->set('motDePasseSauvegarde_confirmation', $injecte)
            ->call('definirMotDePasseSauvegarde')
            ->assertHasErrors(['motDePasseSauvegarde' => 'not_regex']);

        $this->assertNull($user->fresh()->mot_de_passe_sauvegarde);
    }

    public function test_la_copie_pdf_refuse_un_mot_de_passe_deja_enregistre_avec_caractere_de_controle(): void
    {
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-2026-TST-000901', 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'Courrier', 'type_document' => 'Lettre', 'mode_reception' => 'email',
        ]);
        $ecrirePdf = new ReflectionMethod(SauvegardeLocale::class, 'ecrirePdf');
        $cible = storage_path('framework/testing/copie-'.uniqid().'/GEC-2026-TST-000901.pdf');

        $this->expectException(RuntimeException::class);

        try {
            $ecrirePdf->invoke(app(SauvegardeLocale::class), $cible, $courrier, "pass\n--add-attachment", 'passe-partout-123');
        } finally {
            $this->assertDirectoryDoesNotExist(dirname($cible));
        }
    }

    // ===== 11. Validation côté serveur : service d'un entrant =====

    public function test_le_service_dun_entrant_ne_change_jamais_par_le_formulaire_de_modification(): void
    {
        $admin = $this->utilisateur('Administrateur');
        $autreService = Service::factory()->create();
        $courrier = Courrier::create([
            'numero_reference' => 'GEC-2026-TST-000902', 'sens' => 'entrant', 'date_mouvement' => now(),
            'objet' => 'À transférer', 'type_document' => 'Lettre', 'mode_reception' => 'email',
            'priorite' => 'normale', 'confidentialite' => 1, 'statut' => 'en_attente_de_transfert',
        ]);
        CourrierHistorique::create(['courrier_id' => $courrier->id, 'auteur_id' => $admin->id, 'action' => 'creation']);
        $this->actingAs($admin);

        // Champ masqué dans la vue pour un entrant : valeur forcée par la requête.
        Livewire::test(EditForm::class, ['courrierId' => $courrier->id])
            ->set('form.service_id', $autreService->id)
            ->set('form.objet', 'À transférer (corrigé)')
            ->call('enregistrerModification')
            ->assertHasNoErrors();

        $courrier->refresh();
        $this->assertSame('À transférer (corrigé)', $courrier->objet);
        $this->assertNull($courrier->service_id);
        $this->assertSame('en_attente_de_transfert', $courrier->statut);
    }

    // ===== 19. Clickjacking =====

    public function test_aucune_page_ne_peut_etre_affichee_dans_un_cadre(): void
    {
        $reponse = $this->get('/login')->assertHeader('X-Frame-Options', 'DENY');

        $this->assertStringContainsString("frame-ancestors 'none'", (string) $reponse->headers->get('Content-Security-Policy'));
    }

    // ===== 20. Redirection ouverte =====

    public function test_le_changement_de_langue_ne_renvoie_jamais_vers_un_autre_site(): void
    {
        $this->get('/langue/en', ['Referer' => 'https://site-pirate.example/faux-gec'])
            ->assertRedirect(route('home'));

        $this->get('/langue/fr', ['Referer' => url('/login')])
            ->assertRedirect(url('/login'));
    }
}
