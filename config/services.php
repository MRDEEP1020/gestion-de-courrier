<?php

return [

    // Identifiants des services tiers.

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Lecture des scans du dossier surveillé dans le navigateur de l'agent (Tesseract.js) plutôt que par Tesseract sur le serveur.
    // Le serveur reste le secours : un document que le navigateur n'a pas pu lire est repris par la file « ocr ».
    'ocr' => [
        'navigateur' => (bool) env('OCR_NAVIGATEUR', false),
    ],

    // Chemin du programme d'OCR, pour ne pas dépendre du PATH du système.
    'tesseract' => [
        'binary' => env('TESSERACT_PATH', 'tesseract'),
        'tessdata' => env('TESSERACT_TESSDATA_PATH'),
    ],

    // Chemin de Ghostscript, qui convertit chaque page d'un PDF en image avant l'OCR, un PDF échouant proprement sans lui.
    'ghostscript' => [
        'binary' => env('GHOSTSCRIPT_PATH'),
    ],

    // Active le scellement des empreintes et la copie d'archive PDF/A, désactivés en test.
    'archivage' => [
        'scellement_auto' => env('ARCHIVAGE_SCELLEMENT_AUTO', true),
        'pdfa_auto' => env('ARCHIVAGE_PDFA_AUTO', true),
        // Active la préparation de l'aperçu sécurisé en arrière-plan, désactivée en test.
        'apercu_auto' => env('ARCHIVAGE_APERCU_AUTO', true),
    ],

    // Réglages de la copie de secours sur le PC en ZIP chiffrés, désactivée sans dossier ni mot de passe.
    // Copie, sur l'ordinateur de chacun, des fichiers qu'il a ajoutés et de ses dossiers (Paramètres › Mon profil).
    'copie_poste' => [
        'active' => (bool) env('COPIE_POSTE', true),
    ],

    'sauvegarde_locale' => [
        'dossier' => env('GEC_SAUVEGARDE_DOSSIER'),
        'mot_de_passe' => env('GEC_SAUVEGARDE_MOT_DE_PASSE'),
        // Outil qpdf pour les copies personnelles en PDF à deux mots de passe.
        'qpdf' => env('GEC_QPDF_BINAIRE', 'qpdf'),
    ],

    // Dossier de données du stockage objet, pour afficher l'espace libre, vide pour un stockage cloud.
    'stockage' => [
        'chemin_disque' => env('STOCKAGE_CHEMIN_DISQUE'),
    ],

    // Adresse FastCGI du PHP qui sert le site (127.0.0.1:9086 avec Herd, /run/php/php8.4-fpm.sock sur le serveur) :
    // « gec:prechauffer » y charge le code en mémoire. Vide : rien n'est préchauffé.
    'prechauffage' => [
        'fastcgi' => env('PRECHAUFFAGE_FASTCGI'),
    ],

    // Clé de chiffrement des fichiers au repos, à conserver hors du serveur, l'ancienne clé passant dans la liste des clés précédentes.
    'chiffrement' => [
        'cle' => env('GEC_FICHIERS_CLE'),
        'cle_id' => (int) env('GEC_FICHIERS_CLE_ID', 1),
        'cles_precedentes' => env('GEC_FICHIERS_CLES_PRECEDENTES'),
    ],

];
