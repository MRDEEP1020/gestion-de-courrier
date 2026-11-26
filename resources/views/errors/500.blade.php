<x-erreur
    code="500"
    :titre="__('Un problème est survenu de notre côté')"
    :message="__('Ce n\'est pas de votre fait : l\'application a rencontré une erreur inattendue. L\'incident a été enregistré pour l\'équipe technique.')"
    icone="exclamation-triangle"
    ton="#DC2626"
    :reessayer="true"
    :conseils="[
        __('Attendez quelques instants, puis cliquez sur « Réessayer ».'),
        __('Avant de recommencer une action (enregistrement, transfert, validation), vérifiez dans la liste des courriers qu\'elle n\'a pas déjà été prise en compte : cela évite les doublons.'),
        __('Si l\'erreur revient, contactez un administrateur en lui indiquant l\'heure ci-dessous et ce que vous étiez en train de faire.'),
    ]"
    :details="__('Heure de l\'incident : :heure', ['heure' => now()->format('d/m/Y H:i:s')])"
/>
