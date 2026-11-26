<x-erreur
    code="419"
    :titre="__('Page expirée')"
    :message="__('Cette page est restée ouverte trop longtemps ou votre session s\'est terminée. Votre dernière action n\'a pas été prise en compte.')"
    icone="clock"
    ton="#B45309"
    :causes="[
        __('Vous êtes resté inactif au-delà de la durée de session autorisée.'),
        __('La page est restée ouverte pendant la nuit ou en veille.'),
        __('Vous vous êtes reconnecté dans un autre onglet.'),
    ]"
    :conseils="[
        __('Rechargez la page (ou reconnectez-vous si on vous le demande).'),
        __('Refaites ensuite votre dernière action : ce qui était en cours de saisie n\'a pas été enregistré.'),
    ]"
/>
