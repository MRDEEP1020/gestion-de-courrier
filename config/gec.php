<?php

// Réglages propres à GEC : mode démonstration (formation) et mode production.
return [
    // Fichier qui garde le mode choisi ; absent ou illisible = production.
    'mode_fichier' => storage_path('app/mode-gec.json'),

    // Mode démonstration : ses propres base de données et stockage, jamais ceux de la production.
    'demo' => [
        'database' => env('GEC_DEMO_DATABASE', 'gec_demo'),
        'bucket' => env('GEC_DEMO_BUCKET', 'gec-demo'),
        'bucket_sauvegarde' => env('GEC_DEMO_BUCKET_SAUVEGARDE', 'gec-demo-backup'),
        // Mot de passe des comptes de démonstration, affiché sur la page de connexion en mode démo.
        'mot_de_passe' => 'password',
    ],
];
