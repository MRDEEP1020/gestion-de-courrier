<?php

namespace Tests;

use Database\Seeders\PrivilegeSeeder;
use Database\Seeders\ProfilSeeder;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    // Système de privilèges : les Policies vérifient désormais
    // $user->hasPrivilege(...) au lieu de $user->profil?->nom en dur — sans les
    // 5 profils ET leurs privilèges par défaut déjà en base, TOUT test créant
    // un utilisateur via...::firstOrCreate(['nom' => 'Agent']) (le profil
    // existe mais sans aucun privilège) verrait chaque vérification
    // d'autorisation échouer. Semé automatiquement ici plutôt que dans chaque
    // fichier de test : Profil::firstOrCreate() dans les tests existants
    // devient alors un no-op qui retrouve le profil déjà semé, sans toucher aux
    // ~280 tests déjà écrits. Conditionné à RefreshDatabase : un test qui n'a
    // pas de base migrée (ex. ReplicateFichierJobTest, disques fake uniquement)
    // ne doit pas tenter de semer une table inexistante.
    // Refuse de lancer les tests si la configuration est en cache (ex. bouton « Optimiser ») :
    // phpunit.xml serait ignoré et RefreshDatabase viderait la VRAIE base.
    public function createApplication()
    {
        $app = parent::createApplication();

        if ($app->configurationIsCached()) {
            throw new \RuntimeException('Configuration en cache : lancez « php artisan config:clear » avant les tests, sinon ils tourneraient sur la vraie base.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            $this->seed([ProfilSeeder::class, PrivilegeSeeder::class]);
        }
    }

    // AuthenticateSession (groupe web) garde dans
    // la session l'empreinte du mot de passe de la personne connectée et
    // déconnecte si elle ne correspond plus. Dans un navigateur, changer de
    // personne passe toujours par une déconnexion (session vidée) ; un test
    // qui enchaîne actingAs($a) puis actingAs($b) entre deux requêtes HTTP
    // garderait l'empreinte de $a. Chaque actingAs() repart donc d'une
    // empreinte vide, comme une nouvelle connexion.
    public function actingAs(UserContract $user, $guard = null)
    {
        $this->app['session']->forget('password_hash_'.($guard ?? config('auth.defaults.guard')));

        return parent::actingAs($user, $guard);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
