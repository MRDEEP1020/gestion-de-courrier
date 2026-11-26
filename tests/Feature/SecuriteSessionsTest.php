<?php

namespace Tests\Feature;

use App\Models\Profil;
use App\Models\User;
use App\Notifications\ReinitialisationMotDePasseNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// catégorie SESSIONS & CONNEXION : sessions après changement de mot de passe,
// durée de « Rester connecté », réinitialisation du mot de passe sans fuite.
class SecuriteSessionsTest extends TestCase
{
    use RefreshDatabase;

    private function utilisateur(array $attributs = []): User
    {
        return User::factory()->create(['profil_id' => Profil::firstOrCreate(['nom' => 'Collaborateur'])->id, ...$attributs]);
    }

    // ===== 28. Gestion de session =====

    public function test_un_mot_de_passe_change_ailleurs_deconnecte_cette_session(): void
    {
        $user = $this->utilisateur();
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();

        // Changé depuis un autre appareil (ou réinitialisé par l'administrateur).
        $user->forceFill(['password' => 'un-tout-nouveau-mot-de-passe'])->save();

        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    // ===== 30. Expiration =====

    public function test_rester_connecte_dure_quatorze_jours(): void
    {
        $duree = (fn () => $this->getRememberDuration())->call(Auth::guard('web'));

        $this->assertSame(60 * 24 * 14, $duree);
    }

    // ===== 36. Reset de mot de passe =====

    public function test_mot_de_passe_oublie_repond_pareil_que_le_compte_existe_ou_non(): void
    {
        Notification::fake();
        $user = $this->utilisateur(['email' => 'existe@nsia.test']);

        $existe = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'existe@nsia.test']);
        $inconnu = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'personne@nsia.test']);
        // Seconde demande immédiate pour le même compte (limitée par le broker).
        $rapprochee = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'existe@nsia.test']);

        foreach ([$existe, $inconnu, $rapprochee] as $reponse) {
            $reponse->assertSessionHasNoErrors()
                ->assertSessionHas('status', __('passwords.sent'))
                ->assertRedirect(route('password.request'));
        }

        Notification::assertSentToTimes($user, ReinitialisationMotDePasseNotification::class, 1);
    }

    public function test_le_formulaire_de_nouveau_mot_de_passe_ne_revele_pas_les_comptes(): void
    {
        $this->utilisateur(['email' => 'existe@nsia.test']);
        $donnees = ['token' => 'jeton-invente', 'password' => 'Nouveau-mdp-2026!', 'password_confirmation' => 'Nouveau-mdp-2026!'];

        $existe = $this->post(route('password.update'), ['email' => 'existe@nsia.test', ...$donnees]);
        $inconnu = $this->post(route('password.update'), ['email' => 'personne@nsia.test', ...$donnees]);

        $existe->assertSessionHasErrors(['email' => __('passwords.token')]);
        $inconnu->assertSessionHasErrors(['email' => __('passwords.token')]);
    }

    public function test_lemail_de_reinitialisation_part_en_file_et_pointe_toujours_vers_app_url(): void
    {
        Notification::fake();
        $user = $this->utilisateur(['email' => 'victime@nsia.test']);

        // Requête au Host inventé : le lien doit rester sur APP_URL.
        $this->post('http://site-pirate.example/forgot-password', ['email' => 'victime@nsia.test']);

        Notification::assertSentTo($user, ReinitialisationMotDePasseNotification::class, function ($notification) use ($user) {
            $this->assertInstanceOf(ShouldQueue::class, $notification);
            $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/reset-password/', $notification->toMail($user)->actionUrl);

            return true;
        });
    }
}
