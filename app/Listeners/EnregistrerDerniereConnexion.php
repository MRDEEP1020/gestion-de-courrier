<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;

// Enregistre la dernière connexion d'un utilisateur, quel que soit le moyen de connexion.
class EnregistrerDerniereConnexion
{
    public function handle(Login $event): void
    {
        // Force l'écriture, car ce champ est absent des champs modifiables.
        $event->user->forceFill(['derniere_connexion_le' => now()])->save();
    }
}
