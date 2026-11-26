<?php

return [

    // Emplacements où Livewire cherche les composants.

    'component_locations' => [
        resource_path('views/components'),
        resource_path('views/livewire'),
    ],

    // Espaces de noms des composants.

    'component_namespaces' => [
        'layouts' => resource_path('views/layouts'),
        'pages' => resource_path('views/pages'),
    ],

    // Gabarit de page utilisé par défaut pour les composants de page.

    'component_layout' => 'layouts::app',

    // Gabarit d'attente affiché pendant le chargement différé.

    'component_placeholder' => null, // Example: 'placeholders::skeleton'

    // Réglages de la commande de création de composants.

    'make_command' => [
        'type' => 'sfc', // Options: 'sfc', 'mfc', 'class'
        'emoji' => true, // Options: true, false
        'with' => [
            'js' => false,
            'css' => false,
            'test' => false,
        ],
    ],

    // Espace de noms des classes des composants.

    'class_namespace' => 'App\\Livewire',

    // Dossier des classes des composants.

    'class_path' => app_path('Livewire'),

    // Dossier des vues des composants.

    'view_path' => resource_path('views/livewire'),

    // Envoi temporaire de fichiers : disque, règles de validation et nettoyage.

    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'), // Example: 'local', 's3'             | Default: 'default'
        'rules' => ['required', 'file', 'max:20480'],         // Aligné sur ScanPremier (20 Mo)
        'directory' => null,                                  // Example: 'tmp'                     | Default: 'livewire-tmp'
        'middleware' => null,                                 // Example: 'throttle:5,1'            | Default: 'throttle:60,1'
        'preview_mimes' => [                                  // Supported file types for temporary pre-signed file URLs...
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 5, // Max duration (in minutes) before an upload is invalidated...
        'cleanup' => true, // Should cleanup temporary uploads older than 24 hrs...
    ],

    // Rend la page après une redirection au lieu de la recharger.

    'render_on_redirect' => false,

    // Liaison automatique des modèles Eloquent avec les propriétés des composants.

    'legacy_model_binding' => false,

    // Injection automatique des ressources du navigateur dans les pages.

    'inject_assets' => true,

    // Navigation sans rechargement de page, façon application à page unique.

    'navigate' => [
        'show_progress_bar' => true,
        'progress_bar_color' => '#2299dd',
    ],

    // Marqueurs HTML utilisés pour fusionner le rendu avec la page.

    'inject_morph_markers' => true,

    // Clés automatiques pour les éléments des boucles.

    'smart_wire_keys' => true,

    // Thème de pagination par défaut.

    'pagination_theme' => 'tailwind',

    // Jeton de version, qui force le rechargement des ressources.

    'release_token' => 'a',

    // Mode compatible avec une politique de sécurité de contenu stricte.

    'csp_safe' => false,

    // Garde-fous sur le contenu des requêtes reçues.

    'payload' => [
        'max_size' => 1024 * 1024,   // 1MB - maximum request payload size in bytes
        'max_nesting_depth' => 10,   // Maximum depth of dot-notation property paths
        'max_calls' => 50,           // Maximum method calls per request
        'max_components' => 200,     // Maximum components per batch request
    ],
];
