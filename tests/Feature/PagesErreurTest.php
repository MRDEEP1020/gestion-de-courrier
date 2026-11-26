<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

// pages d'erreur expliquées à l'utilisateur (components/erreur.blade.php).
class PagesErreurTest extends TestCase
{
    use RefreshDatabase;

    public function test_chaque_page_derreur_explique_ce_qui_sest_passe_et_que_faire(): void
    {
        foreach ([
            401 => ['Connexion requise', 'Reconnectez-vous'],
            404 => ['Page introuvable', 'n\'existe pas ou n\'existe plus'],
            405 => ['Cette adresse ne s\'ouvre pas ainsi', 'bouton prévu pour cette action'],
            413 => ['Fichier trop volumineux', 'Numérisez en résolution standard'],
            419 => ['Page expirée', 'Rechargez la page'],
            429 => ['Trop de demandes en peu de temps', 'Réessayer'],
            500 => ['Un problème est survenu de notre côté', 'contactez un administrateur'],
            503 => ['GEC est momentanément indisponible', 'Vos courriers et vos données sont conservés'],
        ] as $code => [$titre, $conseil]) {
            $this->view('errors.'.$code, ['exception' => new HttpException($code)])
                ->assertSee('Erreur '.$code)
                ->assertSee($titre)
                ->assertSee($conseil)
                ->assertSee('Page précédente');
        }
    }

    public function test_une_erreur_500_naffiche_jamais_le_message_technique(): void
    {
        $this->view('errors.500', ['exception' => new \Exception('SQLSTATE[HY000] mot de passe root=secret')])
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('secret')
            ->assertSee('Heure de l\'incident');
    }

    public function test_les_pages_429_et_503_annoncent_le_delai_reel_du_serveur(): void
    {
        $this->view('errors.429', ['exception' => new HttpException(429, '', null, ['Retry-After' => 45])])->assertSee('45 secondes');
        $this->view('errors.429', ['exception' => new HttpException(429, '', null, ['Retry-After' => 300])])->assertSee('5 minutes');
        $this->view('errors.429', ['exception' => new HttpException(429)])->assertSee('une minute');
        $this->view('errors.503', ['exception' => new HttpException(503, '', null, ['Retry-After' => 600])])->assertSee('10 minutes');
    }

    public function test_une_adresse_inconnue_affiche_la_page_404_expliquee_aux_visiteurs_et_aux_connectes(): void
    {
        $this->get('/une-adresse-qui-nexiste-pas')->assertNotFound()->assertSee('Page introuvable')->assertSee('Se connecter');

        $this->actingAs(User::factory()->create());
        $this->get('/une-adresse-qui-nexiste-pas')->assertNotFound()->assertSee('Page introuvable')->assertSee('Retour au tableau de bord');
    }
}
