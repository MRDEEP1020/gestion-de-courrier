<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcerHttps;
use App\Livewire\Backend\SecuriteAudit;
use App\Models\Profil;
use App\Models\User;
use App\Services\ChiffrementFichiers;
use Dotenv\Dotenv;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

// catégorie BASE : HTTPS
// imposé, rotation des clés, état de la configuration.
class SecuriteBaseTest extends TestCase
{
    use RefreshDatabase;

    private string $dossier;

    protected function setUp(): void
    {
        parent::setUp();

        // .env jetable : la commande de rotation ne touche jamais le vrai.
        $this->dossier = storage_path('framework/testing/env-'.uniqid());
        File::ensureDirectoryExists($this->dossier);
        $this->app->useEnvironmentPath($this->dossier);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dossier);
        TrustProxies::flushState();

        parent::tearDown();
    }

    private function env(string $contenu): void
    {
        file_put_contents($this->dossier.'/.env', $contenu);
    }

    /**
     * @return array<string, string|null>
     */
    private function lireEnv(): array
    {
        return Dotenv::parse((string) file_get_contents($this->dossier.'/.env'));
    }

    private static function nouvelleCle(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }

    // ===== 1. HTTPS =====

    public function test_hors_production_rien_nest_impose(): void
    {
        config(['app.force_https' => false]);

        $this->get('http://localhost/login')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_une_page_en_http_est_redirigee_vers_la_meme_adresse_en_https(): void
    {
        config(['app.force_https' => true]);

        $this->get('http://localhost/login?retour=courriers')
            ->assertStatus(301)
            ->assertRedirect('https://localhost/login?retour=courriers');
    }

    public function test_un_formulaire_envoye_en_http_est_redirige_sans_perdre_sa_methode(): void
    {
        config(['app.force_https' => true]);

        $this->post('http://localhost/login', ['email' => 'a@b.c'])->assertStatus(308);
    }

    public function test_une_reponse_https_porte_lentete_hsts(): void
    {
        config(['app.force_https' => true]);

        $this->get('https://localhost/login')->assertOk()->assertHeader('Strict-Transport-Security', ForcerHttps::HSTS);
    }

    public function test_derriere_un_serveur_web_de_confiance_le_https_transmis_est_reconnu(): void
    {
        config(['app.force_https' => true]);
        TrustProxies::at(['127.0.0.1']);

        $this->get('http://localhost/login', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', ForcerHttps::HSTS);
    }

    // ===== 4. Rotation des clés =====

    public function test_la_rotation_de_la_cle_des_fichiers_garde_lancienne_en_lecture_seule(): void
    {
        $ancienne = self::nouvelleCle();
        $this->env("APP_NAME=GEC\nGEC_FICHIERS_CLE={$ancienne}\n");
        $archive = (new ChiffrementFichiers([1 => base64_decode(substr($ancienne, 7))], 1))->chiffrerChaine('archive de 2026');

        $this->artisan('gec:rotation-cle', ['cle' => 'fichiers'])->assertSuccessful();

        $env = $this->lireEnv();
        $this->assertNotSame($ancienne, $env['GEC_FICHIERS_CLE']);
        $this->assertSame('2', $env['GEC_FICHIERS_CLE_ID']);
        $this->assertSame("1={$ancienne}", $env['GEC_FICHIERS_CLES_PRECEDENTES']);
        $this->assertSame('GEC', $env['APP_NAME']);

        config(['services.chiffrement' => ['cle' => $env['GEC_FICHIERS_CLE'], 'cle_id' => (int) $env['GEC_FICHIERS_CLE_ID'], 'cles_precedentes' => $env['GEC_FICHIERS_CLES_PRECEDENTES']]]);
        $apres = ChiffrementFichiers::depuisConfiguration();

        $this->assertSame('archive de 2026', $apres->dechiffrerChaine($archive));
        $this->assertSame(2, ChiffrementFichiers::idCle($apres->chiffrerChaine('nouveau document')));
        $this->assertSame([1], $apres->idsClesPrecedentes());

        // Une seconde rotation ajoute la clé n°2 aux précédentes.
        $this->artisan('gec:rotation-cle', ['cle' => 'fichiers'])->assertSuccessful();
        $this->assertSame('3', $this->lireEnv()['GEC_FICHIERS_CLE_ID']);
        $this->assertSame("1={$ancienne},2={$env['GEC_FICHIERS_CLE']}", $this->lireEnv()['GEC_FICHIERS_CLES_PRECEDENTES']);
    }

    public function test_sans_cle_de_fichiers_la_rotation_ne_touche_a_rien(): void
    {
        $this->env("APP_NAME=GEC\n");

        $this->artisan('gec:rotation-cle', ['cle' => 'fichiers'])->assertFailed();

        $this->assertSame("APP_NAME=GEC\n", file_get_contents($this->dossier.'/.env'));
    }

    public function test_la_creation_de_cle_ne_remplace_jamais_une_cle_existante(): void
    {
        $cle = self::nouvelleCle();
        $this->env("GEC_FICHIERS_CLE={$cle}\n");

        $this->artisan('gec:cle-fichiers')->assertSuccessful();

        $this->assertSame($cle, $this->lireEnv()['GEC_FICHIERS_CLE']);
    }

    public function test_la_rotation_de_app_key_rechiffre_les_colonnes_chiffrees(): void
    {
        $ancienne = self::nouvelleCle();
        config(['app.key' => $ancienne]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        $user = User::factory()->create();
        $user->forceFill(['mot_de_passe_sauvegarde' => 'copie-du-pc-2026'])->save();
        $this->env("APP_NAME=GEC\nAPP_KEY={$ancienne}\n");

        $this->artisan('gec:rotation-cle', ['cle' => 'application'])->assertSuccessful();

        $env = $this->lireEnv();
        $this->assertNotSame($ancienne, $env['APP_KEY']);
        $this->assertSame($ancienne, $env['APP_PREVIOUS_KEYS']);

        $stocke = DB::table('users')->where('id', $user->id)->value('mot_de_passe_sauvegarde');
        $nouvelle = new Encrypter(base64_decode(substr($env['APP_KEY'], 7)), config('app.cipher'));
        $this->assertSame('copie-du-pc-2026', $nouvelle->decrypt($stocke, false));

        $this->expectException(DecryptException::class);
        (new Encrypter(base64_decode(substr($ancienne, 7)), config('app.cipher')))->decrypt($stocke, false);
    }

    public function test_la_rotation_de_app_key_refuse_une_configuration_qui_ne_correspond_pas_au_env(): void
    {
        $contenu = 'APP_KEY='.self::nouvelleCle()."\n";
        $this->env($contenu);

        $this->artisan('gec:rotation-cle', ['cle' => 'application'])->assertFailed();

        $this->assertSame($contenu, file_get_contents($this->dossier.'/.env'));
    }

    // ===== 2. Variables d'environnement =====

    public function test_letat_de_la_configuration_est_affiche_aux_administrateurs(): void
    {
        config(['app.debug' => true, 'app.force_https' => false, 'services.sauvegarde_locale.mot_de_passe' => 'court']);

        $this->actingAs(User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => 'Administrateur'])->id]));

        Livewire::test(SecuriteAudit::class)->set('onglet', 'systeme')
            ->assertSee(__('Configuration'))
            ->assertSee(__('APP_DEBUG=true affiche le détail des erreurs (requêtes, chemins, extraits de code) à n\'importe quel visiteur.'))
            ->assertSee(__('GEC_SAUVEGARDE_MOT_DE_PASSE : au moins 12 caractères.'))
            ->assertSee(__('Environnement : :env. Ces points ne sont exigés qu\'en production.', ['env' => 'testing']));
    }
}
