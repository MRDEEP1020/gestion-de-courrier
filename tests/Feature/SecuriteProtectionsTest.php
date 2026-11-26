<?php

namespace Tests\Feature;

use App\Livewire\Settings\Profile;
use App\Models\Profil;
use App\Models\TentativeConnexion;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

// catégorie PROTECTIONS :
// CSP et en-têtes, uploads, limitation de débit, brute force.
class SecuriteProtectionsTest extends TestCase
{
    use RefreshDatabase;

    private function utilisateur(array $attributs = []): User
    {
        return User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => 'Collaborateur'])->id, ...$attributs]);
    }

    private static function png(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    // ===== 21-22. CSP et en-têtes =====

    public function test_une_page_porte_une_csp_a_nonce_et_les_entetes_de_securite(): void
    {
        $reponse = $this->get('/login');
        $csp = (string) $reponse->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", $csp);
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $csp, $nonce);

        foreach (["object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'none'", "default-src 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $csp);
        }

        // Les scripts en ligne de la page portent le nonce de la politique.
        $this->assertStringContainsString('nonce="'.$nonce[1].'"', $reponse->getContent());

        $reponse->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    }

    public function test_chaque_page_recoit_un_nonce_different(): void
    {
        $premier = $this->get('/login')->headers->get('Content-Security-Policy');
        $second = $this->get('/login')->headers->get('Content-Security-Policy');

        $this->assertNotSame($premier, $second);
    }

    // ===== 23. Uploads =====

    public function test_une_image_envoyee_sous_une_extension_trompeuse_est_refusee(): void
    {
        Storage::fake('s3');
        $user = $this->utilisateur();
        $this->actingAs($user);

        // Vraie image PNG, nommée « .html » : le contenu passe mimes:, pas le nom.
        Livewire::test(Profile::class)
            ->set('photo', UploadedFile::fake()->createWithContent('photo.html', self::png()))
            ->assertHasErrors(['photo' => 'extensions']);

        $this->assertNull($user->fresh()->photo_path);
    }

    public function test_la_photo_de_profil_nest_servie_que_comme_image(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('avatars/1/ok.png', self::png());
        Storage::disk('s3')->put('avatars/1/piege.html', self::png());
        $this->actingAs($this->utilisateur());

        $this->get(route('utilisateurs.photo', $this->utilisateur(['photo_path' => 'avatars/1/ok.png'])))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");

        $this->get(route('utilisateurs.photo', $this->utilisateur(['photo_path' => 'avatars/1/piege.html'])))
            ->assertNotFound();
    }

    // ===== 25. Limitation de débit =====

    public function test_la_limite_globale_compte_par_personne_connectee(): void
    {
        $user = $this->utilisateur();
        $requete = Request::create('/dashboard');
        $requete->setUserResolver(fn () => $user);

        $limite = RateLimiter::limiter('web')($requete);

        $this->assertInstanceOf(Limit::class, $limite);
        $this->assertSame(300, $limite->maxAttempts);
        $this->assertSame('utilisateur:'.$user->id, $limite->key);
    }

    // ===== 26. Brute force : pulvérisation depuis un même poste =====

    public function test_trop_dechecs_depuis_un_poste_bloquent_meme_un_bon_mot_de_passe(): void
    {
        $user = $this->utilisateur(['email' => 'victime@nsia.test', 'password' => 'bon-mot-de-passe']);

        // 20 échecs récents depuis cette adresse, sur 20 comptes différents.
        foreach (range(1, 20) as $n) {
            TentativeConnexion::create(['email' => "compte{$n}@nsia.test", 'resultat' => TentativeConnexion::ECHEC, 'ip' => '127.0.0.1']);
        }

        $this->post('/login', ['email' => 'victime@nsia.test', 'password' => 'bon-mot-de-passe'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Une autre adresse n'est pas concernée.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.8'])
            ->post('/login', ['email' => 'victime@nsia.test', 'password' => 'bon-mot-de-passe']);
        $this->assertAuthenticatedAs($user);
    }
}
