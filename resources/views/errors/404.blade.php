<x-erreur
    code="404"
    :titre="__('Page introuvable')"
    :message="__('L\'adresse demandée n\'existe pas ou n\'existe plus. Rien n\'a été modifié.')"
    icone="magnifying-glass"
    ton="#465FFF"
    :sidebar="true"
    :causes="[
        __('L\'adresse a été mal saisie, ou le lien reçu est incomplet (copié en partie).'),
        __('Le courrier, le dossier ou la page a été supprimé, déplacé ou n\'est plus disponible.'),
        __('Le lien vient d\'une ancienne version de l\'application.'),
    ]"
    :conseils="[
        __('Vérifiez l\'adresse, ou revenez à la page précédente.'),
        __('Pour retrouver un courrier, utilisez la recherche en haut de l\'écran (numéro de référence, objet ou expéditeur).'),
    ]"
/>
