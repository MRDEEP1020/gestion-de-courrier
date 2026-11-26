<?php

use Laravel\Fortify\Features;

return [

    // Garde d'authentification utilisée par Fortify.

    'guard' => 'web',

    // Broker de mots de passe utilisé pour la réinitialisation.

    'passwords' => 'users',

    // Champ qui sert d'identifiant de connexion, ici l'adresse e-mail.

    'username' => 'email',

    'email' => 'email',

    // Met les identifiants en minuscules à l'enregistrement et à la connexion.

    'lowercase_usernames' => true,

    // Page d'arrivée après une connexion réussie.

    'home' => '/dashboard',

    'redirects' => [
        'logout' => '/login',
    ],

    // Préfixe et sous-domaine des routes de Fortify.

    'prefix' => '',

    'domain' => null,

    // Middlewares appliqués aux routes de Fortify.

    'middleware' => ['web'],

    // Limiteurs de débit de la connexion.

    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
        'passkeys' => 'passkeys',
    ],

    // Active ou non les routes des vues d'inscription et de connexion.

    'views' => true,

    // Réglages des clés d'accès.

    'passkeys' => [
        'relying_party_id' => parse_url(config('app.url'), PHP_URL_HOST),
        'allowed_origins' => [config('app.url')],
        'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', config('app.key')),
        'timeout' => 60000,
    ],

    // Fonctionnalités de Fortify activées dans l'application.

    'features' => [
        // Désactive l'inscription libre, les comptes étant créés par un administrateur avec leur profil.
        Features::resetPasswords(),
        Features::emailVerification(),
        // Désactive la double authentification et les clés d'accès, dont la page de gestion est retirée.
    ],

];
