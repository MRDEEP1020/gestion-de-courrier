<x-erreur
    code="401"
    :titre="__('Connexion requise')"
    :message="__('Vous devez être connecté pour ouvrir cette page.')"
    icone="user-circle"
    ton="#15296B"
    :causes="[
        __('Votre session a expiré après un temps d\'inactivité.'),
        __('Vous vous êtes déconnecté depuis un autre onglet ou un autre poste.'),
    ]"
    :conseils="[
        __('Reconnectez-vous avec vos identifiants professionnels, puis rouvrez la page.'),
    ]"
/>
