<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

// Redirige vers le renouvellement du mot de passe tant qu'il est à renouveler, sauf pour cette page, la déconnexion, Livewire et les canaux temps réel.
class ExigerMotDePasseAJour
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Reconnaît les requêtes Livewire à leur en-tête, car leur nom de route est différent.
        // Un accès limité à un courrier (lien d'e-mail) ne passe pas par le renouvellement : il ne donne pas accès à GEC.
        if (
            $user === null
            || \App\Services\AccesRestreint::actif()
            || ! $user->doitRenouvelerMotDePasse()
            || Livewire::isLivewireRequest()
            || $request->routeIs('mot-de-passe.renouveler*', 'logout', '*livewire.*')
            || $request->is('broadcasting/*')
        ) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('Votre mot de passe doit être renouvelé.'));
        }

        // Garde la page demandée pour l'ouvrir après le renouvellement.
        return redirect()->guest(route('mot-de-passe.renouveler'));
    }
}
