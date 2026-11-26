<?php

use App\Models\User;

return [

    // Garde et broker de mots de passe utilisés par défaut pour l'authentification.

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    // Gardes d'authentification, qui décrivent comment les utilisateurs sont identifiés à chaque requête.

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
            // Garde la session « Rester connecté » 14 jours, en minutes, au lieu de 400.
            'remember' => (int) env('AUTH_REMEMBER_MINUTES', 60 * 24 * 14),
        ],
    ],

    // Fournisseurs d'utilisateurs, qui décrivent où ils sont lus.

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    // Réglages de réinitialisation des mots de passe : table, durée du jeton et délai entre deux demandes.

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    // Durée avant de redemander le mot de passe pour une action sensible.

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
