<?php

namespace App\Http\Middleware;

use App\Services\AccesRestreint;
use Closure;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

// Accès limité à un courrier (lien d'e-mail ou de push sans être connecté) : seules les pages de ce courrier
// s'ouvrent ; toute autre page ramène à sa fiche. Les actions Livewire sont filtrées par les crochets de
// l'AppServiceProvider (composant et méthodes permis), pas ici.
class LimiterAccesRestreint
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null || ! AccesRestreint::actif()) {
            return $next($request);
        }

        if (
            Livewire::isLivewireRequest()
            || $request->routeIs('*livewire.*', 'flux.*', 'lien.connexion', 'acces.quitter', 'logout', 'push.*', 'langue.changer')
            || $request->is('broadcasting/*', 'flux/*')
            || AccesRestreint::routeAutorisee($request)
        ) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('Accès limité à un seul courrier : connectez-vous à GEC.'));
        }

        return redirect()->to(AccesRestreint::adresseDuCourrier())
            ->with('status', __('Accès limité à ce courrier : connectez-vous à GEC pour ouvrir le reste de la plateforme.'));
    }
}
