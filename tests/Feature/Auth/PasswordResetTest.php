<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ReinitialisationMotDePasseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ReinitialisationMotDePasseNotification::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ReinitialisationMotDePasseNotification::class, function ($notification) {
            $response = $this->get(route('password.reset', $notification->token));

            $response->assertOk();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ReinitialisationMotDePasseNotification::class, function ($notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login', absolute: false));

            return true;
        });
    }

    public function test_un_lien_deja_utilise_ne_permet_plus_de_changer_le_mot_de_passe(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ReinitialisationMotDePasseNotification::class, function ($notification) use ($user) {
            // Avant l'usage : le formulaire s'affiche.
            $this->get(route('password.reset', ['token' => $notification->token, 'email' => $user->email]))
                ->assertOk()->assertDontSee('data-test="lien-invalide"', false);

            $this->post(route('password.update'), [
                'token' => $notification->token, 'email' => $user->email,
                'password' => 'Premier-Mdp-2026!a', 'password_confirmation' => 'Premier-Mdp-2026!a',
            ])->assertSessionHasNoErrors();

            // Après l'usage : plus de formulaire, et un second changement est refusé.
            $this->get(route('password.reset', ['token' => $notification->token, 'email' => $user->email]))
                ->assertOk()->assertSee('data-test="lien-invalide"', false);

            $this->post(route('password.update'), [
                'token' => $notification->token, 'email' => $user->email,
                'password' => 'Second-Mdp-2026!b', 'password_confirmation' => 'Second-Mdp-2026!b',
            ])->assertSessionHasErrors('email');

            return true;
        });

        $this->assertTrue(\Hash::check('Premier-Mdp-2026!a', $user->fresh()->password));
    }
}
