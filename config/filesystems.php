<?php

return [

    // Disque de fichiers utilisé par défaut.

    'default' => env('FILESYSTEM_DISK', 'local'),

    // Disques de fichiers disponibles, avec leur pilote.

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // Déclare un pilote chiffré en AES-256 avec la clé des fichiers, aussi pour la copie de secours.
        // Documents : stockage S3, ou disque du serveur lui-même avec STOCKAGE_PILOTE=local (même chiffrement). Le nom
        // « s3 » reste celui du disque principal dans le code ; « bucket » est alors le sous-dossier de STOCKAGE_RACINE.
        's3' => env('STOCKAGE_PILOTE', 's3') === 'local' ? [
            'driver' => 'local-chiffre',
            'racine' => env('STOCKAGE_RACINE') ?: storage_path('app/documents'),
            'bucket' => env('STOCKAGE_BUCKET', 'principal'),
            'throw' => false,
            'report' => false,
        ] : [
            'driver' => 's3-chiffre',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        // Copie de secours écrite en arrière-plan après le disque principal, jamais lue directement, et ignorée si elle n'est pas configurée.
        's3_backup' => [
            'driver' => 's3-chiffre',
            'key' => env('AWS_BACKUP_ACCESS_KEY_ID'),
            'secret' => env('AWS_BACKUP_SECRET_ACCESS_KEY'),
            'region' => env('AWS_BACKUP_DEFAULT_REGION'),
            'bucket' => env('AWS_BACKUP_BUCKET'),
            'url' => env('AWS_BACKUP_URL'),
            'endpoint' => env('AWS_BACKUP_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_BACKUP_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    // Liens symboliques créés par la commande de liaison du stockage.

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
