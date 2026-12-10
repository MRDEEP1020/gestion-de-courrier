<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Bouton « mode clair ou sombre » de la barre du haut : le choix est gardé sur le compte.
class ApparenceBoutonTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_choix_est_enregistre_sur_le_compte(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('apparence.enregistrer'), ['apparence' => 'dark'])->assertNoContent();

        $this->assertSame('dark', $user->refresh()->apparence);
    }

    public function test_une_valeur_inconnue_est_refusee(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('apparence.enregistrer'), ['apparence' => 'rose'])->assertUnprocessable();
    }

    public function test_un_visiteur_non_connecte_ne_peut_rien_changer(): void
    {
        $this->postJson(route('apparence.enregistrer'), ['apparence' => 'dark'])->assertUnauthorized();
    }
}
