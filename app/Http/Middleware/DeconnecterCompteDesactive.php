<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

// Déconnecte immédiatement un compte désactivé, même avec une session ouverte ou « Rester connecté ».
class DeconnecterCompteDesactive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->actif) {
            return $next($request);
        }

        // Invalide aussi l'ancien jeton « Rester connecté ».
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Répond « page expirée » à une action de page déjà ouverte.
        if (Livewire::isLivewireRequest() || $request->expectsJson()) {
            abort(419);
        }

        return redirect()->route('login')->with('status', __('Votre compte a été désactivé : contactez l\'administrateur de la plateforme.'));
    }
}
