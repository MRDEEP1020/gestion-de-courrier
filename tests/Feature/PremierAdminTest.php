<?php

namespace Tests\Feature;

use App\Models\Profil;
use App\Models\User;
use Database\Seeders\ProfilSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Mise en production : création du premier administrateur, sans compte de test au mot de passe connu.
class PremierAdminTest extends TestCase
{
    use RefreshDatabase;

    private function lancer(string $motDePasse, string $confirmation)
    {
        return $this->artisan('gec:premier-admin')
            ->expectsQuestion('Nom et prénom', 'Marie Ngo')
            ->expectsQuestion('Adresse e-mail', 'Marie.Ngo@exemple.com')
            ->expectsQuestion('Mot de passe (saisie masquée)', $motDePasse)
            ->expectsQuestion('Mot de passe, une seconde fois', $confirmation);
    }

    public function test_le_premier_administrateur_est_cree(): void
    {
        $this->seed(ProfilSeeder::class);

        $this->lancer('Un-Mot-De-Passe-Solide-2026!', 'Un-Mot-De-Passe-Solide-2026!')->assertSuccessful();

        $admin = User::where('email', 'marie.ngo@exemple.com')->firstOrFail();
        $this->assertSame('Administrateur', $admin->profil->nom);
        $this->assertTrue(Hash::check('Un-Mot-De-Passe-Solide-2026!', $admin->password));
        $this->assertNotNull($admin->mot_de_passe_change_le);

        // Une seconde exécution ne crée pas d'autre administrateur.
        $this->artisan('gec:premier-admin')->assertFailed();
    }

    public function test_une_confirmation_differente_ne_cree_rien(): void
    {
        $this->seed(ProfilSeeder::class);

        $this->lancer('Un-Mot-De-Passe-Solide-2026!', 'autre-chose')->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_sans_profil_la_commande_refuse(): void
    {
        Profil::query()->delete();

        $this->artisan('gec:premier-admin')->assertFailed();
    }

    public function test_le_compte_d_essai_n_est_pas_cree_en_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--force' => true]);

        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }
}
