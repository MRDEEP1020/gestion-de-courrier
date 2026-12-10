<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\LienReinitialisationEnvoye;
use App\Http\Responses\ReinitialisationRefusee;
use App\Models\TentativeConnexion;
use App\Models\User;
use App\Services\TentativesConnexion;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /** Enregistre les services de l'application. */
    public function register(): void
    {
        // Ne révèle plus si un compte existe dans les réponses de réinitialisation.
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, LienReinitialisationEnvoye::class);
        $this->app->singleton(FailedPasswordResetResponse::class, ReinitialisationRefusee::class);
    }

    /** Démarre les services de l'application. */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /** Configure les actions de Fortify. */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        // Refuse la connexion d'un compte désactivé, même avec le bon mot de passe.
        Fortify::authenticateUsing(function (Request $request) {
            $suivi = app(TentativesConnexion::class);
            $email = (string) $request->email;

            // Refuse une adresse qui accumule trop d'échecs sur tous les comptes.
            if ($fin = $suivi->ipBloqueeJusqua($request->ip())) {
                $suivi->enregistrer($email, TentativeConnexion::BLOQUEE, $request);

                throw ValidationException::withMessages([
                    Fortify::username() => __('Trop de tentatives échouées depuis ce poste. Réessayez dans :n minute(s).', ['n' => max(1, (int) ceil(now()->diffInSeconds($fin) / 60))]),
                ]);
            }

            // Refuse un compte bloqué après trois échecs, même avec le bon mot de passe.
            if ($fin = $suivi->bloqueJusqua($email)) {
                $suivi->enregistrer($email, TentativeConnexion::BLOQUEE, $request);

                throw ValidationException::withMessages([
                    Fortify::username() => __('Trop de tentatives échouées. Réessayez dans :n minute(s) ou contactez l\'administrateur.', ['n' => max(1, (int) ceil(now()->diffInSeconds($fin) / 60))]),
                ]);
            }

            $user = User::where('email', $email)->first();

            if ($user && Hash::check($request->password, $user->password) && $user->actif) {
                return $user;
            }

            $suivi->enregistrer($email, TentativeConnexion::ECHEC, $request, $user?->id);

            return null;
        });
    }

    /** Configure les vues de Fortify. */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('livewire.auth.login'));
        Fortify::verifyEmailView(fn () => view('livewire.auth.verify-email'));
        Fortify::twoFactorChallengeView(fn () => view('livewire.auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('livewire.auth.confirm-password'));
        Fortify::registerView(fn () => view('livewire.auth.register'));
        // Un lien déjà utilisé ou expiré n'affiche plus le formulaire : le jeton est supprimé dès le premier changement réussi.
        Fortify::resetPasswordView(function (\Illuminate\Http\Request $request) {
            $utilisateur = \App\Models\User::where('email', (string) $request->query('email'))->first();
            $lienValide = $utilisateur !== null
                && \Illuminate\Support\Facades\Password::broker()->tokenExists($utilisateur, (string) $request->route('token'));

            return view('livewire.auth.reset-password', ['lienValide' => $lienValide]);
        });
        Fortify::requestPasswordResetLinkView(fn () => view('livewire.auth.forgot-password'));
    }

    /** Configure la limitation de débit. */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // Limite à 300 requêtes par minute et par personne ou adresse, pour bloquer une aspiration automatisée.
        RateLimiter::for('web', fn (Request $request) => Limit::perMinute(300)
            ->by($request->user() ? 'utilisateur:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip()));

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
