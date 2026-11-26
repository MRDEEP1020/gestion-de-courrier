<?php

namespace Tests\Feature\Auth;

use App\Livewire\Backend\SecuriteAudit;
use App\Models\Profil;
use App\Models\TentativeConnexion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

// blocage après 5 échecs + journal (App\Services\TentativesConnexion).
class TentativesConnexionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le limiteur de débit de Fortify (5/minute) est distinct du blocage testé ici.
        RateLimiter::for('login', fn () => \Illuminate\Cache\RateLimiting\Limit::none());
    }

    private function echouer(string $email, int $fois): void
    {
        for ($i = 0; $i < $fois; $i++) {
            $this->post(route('login.store'), ['email' => $email, 'password' => 'faux-'.$i]);
            // Le limiteur de débit de Fortify (5/minute) est distinct du blocage testé ici.
            RateLimiter::clear(\Illuminate\Support\Str::lower($email).'|127.0.0.1');
        }
    }

    public function test_trois_echecs_bloquent_meme_avec_le_bon_mot_de_passe(): void
    {
        $user = User::factory()->create(['password' => 'bon-mot-de-passe']);

        $this->echouer($user->email, 3);
        $this->assertSame(3, TentativeConnexion::where('resultat', 'echec')->count());

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'bon-mot-de-passe'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(1, TentativeConnexion::where('resultat', 'bloquee')->count());
    }

    public function test_le_blocage_prend_fin_apres_quinze_minutes(): void
    {
        $user = User::factory()->create(['password' => 'bon-mot-de-passe']);
        $this->echouer($user->email, 3);

        $this->travel(16)->minutes();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'bon-mot-de-passe']);
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, TentativeConnexion::where('resultat', 'reussie')->count());
    }

    public function test_une_connexion_reussie_remet_le_compteur_a_zero(): void
    {
        $user = User::factory()->create(['password' => 'bon-mot-de-passe']);
        $this->echouer($user->email, 2);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'bon-mot-de-passe']);
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));

        $this->echouer($user->email, 2);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'bon-mot-de-passe']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_ladministrateur_voit_et_debloque_un_compte(): void
    {
        $user = User::factory()->create(['password' => 'bon-mot-de-passe']);
        $this->echouer($user->email, 3);

        $admin = User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => 'Administrateur'])->id]);
        $this->actingAs($admin);

        Livewire::test(SecuriteAudit::class, ['onglet' => 'connexions'])
            ->assertSee($user->email)
            ->assertSee('Comptes bloqués en ce moment')
            ->call('debloquer', $user->email)
            ->assertDontSee('Comptes bloqués en ce moment');

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'bon-mot-de-passe']);
        $this->assertAuthenticatedAs($user);
    }
}
