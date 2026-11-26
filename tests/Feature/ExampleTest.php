<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// L'adresse racine n'affiche plus la page d'accueil de Laravel : elle mène à la connexion ou au tableau de bord.
class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_racine_mene_un_visiteur_a_la_connexion(): void
    {
        $this->get(route('home'))->assertRedirect(route('login'));
    }

    public function test_la_racine_mene_une_personne_connectee_au_tableau_de_bord(): void
    {
        $this->actingAs(User::factory()->create())->get(route('home'))->assertRedirect(route('dashboard'));
    }
}
