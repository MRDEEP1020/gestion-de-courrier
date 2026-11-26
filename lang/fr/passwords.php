<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Password Reset Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are the default lines which match reasons
    | that are given by the password broker for a password update attempt
    | outcome such as failure due to an invalid password / reset token.
    |
    */

    'reset' => 'Votre mot de passe a été réinitialisé.',
    // Audit sécurité 2026-11-17 : même message que le compte existe ou non
    // (voir App\Http\Responses\LienReinitialisationEnvoye).
    'sent' => 'Si un compte correspond à cette adresse, un lien de réinitialisation vient de lui être envoyé par e-mail.',
    'throttled' => 'Merci de patienter avant de réessayer.',
    'token' => 'Ce jeton de réinitialisation de mot de passe est invalide.',
    'user' => 'Aucun utilisateur trouvé avec cette adresse e-mail.',

];
