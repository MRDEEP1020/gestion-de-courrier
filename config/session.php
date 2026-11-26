<?php

use Illuminate\Support\Str;

return [

    // Pilote de session utilisé par défaut.

    'driver' => env('SESSION_DRIVER', 'database'),

    // Durée de vie des sessions, en minutes.

    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    // Chiffrement des données de session.

    'encrypt' => env('SESSION_ENCRYPT', false),

    // Dossier des sessions quand elles sont stockées dans des fichiers.

    'files' => storage_path('framework/sessions'),

    // Connexion à la base de données pour les sessions.

    'connection' => env('SESSION_CONNECTION'),

    // Table des sessions en base de données.

    'table' => env('SESSION_TABLE', 'sessions'),

    // Magasin de cache pour les sessions.

    'store' => env('SESSION_STORE'),

    // Probabilité de nettoyer les anciennes sessions.

    'lottery' => [2, 100],

    // Nom du cookie de session.

    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug((string) env('APP_NAME', 'laravel')).'-session',
    ),

    // Chemin du cookie de session.

    'path' => env('SESSION_PATH', '/'),

    // Domaine du cookie de session.

    'domain' => env('SESSION_DOMAIN'),

    // Limite le cookie de session au https.

    // Marque le cookie de session comme sécurisé dès que le https est forcé.
    'secure' => (bool) env('SESSION_SECURE_COOKIE', env('APP_FORCE_HTTPS', env('APP_ENV', 'production') === 'production')),

    // Interdit à JavaScript de lire le cookie de session.

    'http_only' => env('SESSION_HTTP_ONLY', true),

    // Règle de même site du cookie, contre les requêtes venues d'un autre site.

    'same_site' => env('SESSION_SAME_SITE', 'lax'),

    // Cookies partitionnés pour les contextes tiers.

    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

    // Format de sérialisation des données de session.

    'serialization' => 'json',

];
