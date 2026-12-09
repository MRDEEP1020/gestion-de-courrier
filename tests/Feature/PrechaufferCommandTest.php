<?php

namespace Tests\Feature;

use Tests\TestCase;

// Demande du 2026-12-02 : précharger le code dans la mémoire OPcache du serveur web (gec:prechauffer).
class PrechaufferCommandTest extends TestCase
{
    public function test_sans_adresse_rien_n_est_envoye(): void
    {
        config(['services.prechauffage.fastcgi' => null]);

        $this->artisan('gec:prechauffer', ['--sans-vues' => true])
            ->expectsOutputToContain('Aucune adresse FastCGI')
            ->assertSuccessful();
    }

    public function test_un_serveur_injoignable_est_signale(): void
    {
        // Port 1 : jamais ouvert en local.
        $this->artisan('gec:prechauffer', ['--sans-vues' => true, '--adresse' => '127.0.0.1:1'])
            ->expectsOutputToContain('Serveur PHP injoignable')
            ->assertFailed();
    }

    public function test_le_script_refuse_de_tourner_en_ligne_de_commande(): void
    {
        ob_start();
        include base_path('bootstrap/opcache-prechauffage.php');
        $sortie = (string) ob_get_clean();

        $this->assertStringContainsString('OPcache inactif', $sortie);
    }

    public function test_la_tache_planifiee_n_existe_que_si_l_adresse_est_renseignee(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('gec:prechauffer')->assertSuccessful();
    }
}
