<x-erreur
    code="405"
    :titre="__('Cette adresse ne s\'ouvre pas ainsi')"
    :message="__('Cette adresse sert à envoyer une action depuis un bouton ou un formulaire ; elle ne peut pas être ouverte directement dans le navigateur.')"
    icone="no-symbol"
    ton="#B45309"
    :sidebar="true"
    :causes="[
        __('Vous avez ouvert ou rechargé un lien qui correspond à une action (par exemple une déconnexion ou un envoi de formulaire).'),
        __('Un favori ou un lien enregistré pointe vers cette adresse.'),
    ]"
    :conseils="[
        __('Revenez à l\'application et utilisez le bouton prévu pour cette action.'),
    ]"
/>
