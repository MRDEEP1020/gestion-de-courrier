<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccesRestreint;
use App\Services\TentativesConnexion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

// Ouvre le courrier visé par le lien d'une notification (e-mail, push) :
// - déjà connecté normalement en tant que destinataire : la fiche, avec tout GEC ;
// - sinon : un ACCÈS LIMITÉ à ce seul courrier (voir App\Services\AccesRestreint), jamais le compte complet ;
// - lien expiré ou modifié, compte désactivé ou bloqué : la connexion habituelle, puis la fiche.
class LienConnexionController extends Controller
{
    private const ONGLETS = ['general', 'pieces-jointes', 'circuit', 'historique', 'commentaires'];

    public function __invoke(Request $request, User $user, int $courrier, TentativesConnexion $suivi): RedirectResponse|View
    {
        $onglet = in_array($request->query('onglet'), self::ONGLETS, true) ? $request->query('onglet') : null;
        $fiche = route('courriers.show', array_filter(['courrierId' => $courrier, 'onglet' => $onglet]));
        $actuel = $request->user();
        $restreint = AccesRestreint::actif();

        // Déjà connecté normalement en tant que destinataire : la fiche, tout simplement.
        // Le repère « depuis » permet à ce nouvel onglet de passer le courrier à un onglet GEC déjà ouvert, puis de se fermer.
        if ($actuel?->is($user) && ! $restreint) {
            return redirect()->to($fiche.(str_contains($fiche, '?') ? '&' : '?').'depuis=lien');
        }

        $utilisable = $request->hasValidSignature()
            && $user->actif
            && ! $suivi->bloqueJusqua($user->email)
            && ! $suivi->ipBloqueeJusqua($request->ip());

        // Lien expiré ou modifié, compte désactivé ou bloqué : connexion habituelle, puis la fiche.
        if (! $utilisable) {
            if ($actuel && ! $restreint) {
                return redirect()->to($fiche);
            }

            if ($actuel) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            $request->session()->put('url.intended', $fiche);

            return redirect()->route('login')->with('status', __('Ce lien n\'est plus valable : connectez-vous pour ouvrir le courrier.'));
        }

        // Une autre personne est connectée sur ce navigateur (poste partagé) : on demande avant de changer de compte.
        if ($actuel && ! $actuel->is($user) && ! $request->isMethod('post')) {
            return view('auth.lien-autre-compte', ['destinataire' => $user, 'actuel' => $actuel]);
        }

        if ($actuel && ! $actuel->is($user)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if (! $request->user()?->is($user)) {
            // Connexion journalisée comme les autres (écouteurs de l'événement Login), qui lèvent un ancien accès limité.
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        // Accès limité à ce courrier (le dernier lien ouvert remplace le précédent).
        AccesRestreint::ouvrir($courrier);

        return redirect()->to($fiche);
    }
}
