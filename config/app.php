<?php

return [

    // Nom de l'application, utilisé dans les notifications et l'interface.

    'name' => env('APP_NAME', 'Laravel'),

    // Environnement dans lequel l'application s'exécute, défini dans le fichier .env.

    'env' => env('APP_ENV', 'production'),

    // Mode de débogage, qui affiche les erreurs détaillées quand il est activé.

    'debug' => (bool) env('APP_DEBUG', false),

    // Adresse de base de l'application, utilisée pour générer les liens.

    'url' => env('APP_URL', 'http://localhost'),

    // Impose le https : redirection, en-tête HSTS et liens en https, actif par défaut en production.
    'force_https' => (bool) env('APP_FORCE_HTTPS', env('APP_ENV', 'production') === 'production'),

    // Adresse du serveur web placé devant l'application, sinon la redirection vers le https boucle.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Fuseau horaire de l'application, pour les dates et les heures.

    'timezone' => env('APP_TIMEZONE', 'Africa/Douala'),

    // Ville imprimée sur les documents, comme la décharge de remise de l'original.
    'ville' => env('APP_VILLE', 'Douala'),

    // Langue par défaut de l'application, et langue de repli.

    'locale' => env('APP_LOCALE', 'fr'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'fr'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    // Clé de chiffrement de l'application.

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', '')),
        ),
    ],

    // Pilote du mode maintenance.

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    // Interrupteur de la page des statistiques et rapports, bloquée pour tous quand il est faux.
    'statistiques_actives' => (bool) env('GEC_STATISTIQUES_ACTIVES', false),

];
