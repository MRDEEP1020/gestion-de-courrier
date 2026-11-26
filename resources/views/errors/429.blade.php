@php
    // Affiche le délai réel annoncé par le serveur.
    $secondes = (int) ($exception->getHeaders()['Retry-After'] ?? 0);
    $attente = $secondes >= 120 ? __(':n minutes', ['n' => (int) ceil($secondes / 60)]) : ($secondes > 0 ? __(':n secondes', ['n' => $secondes]) : null);
@endphp
<x-erreur
    code="429"
    :titre="__('Trop de demandes en peu de temps')"
    :message="$attente ? __('Par sécurité, l\'accès est suspendu un court instant. Patientez :attente, puis réessayez.', ['attente' => $attente]) : __('Par sécurité, l\'accès est suspendu un court instant. Patientez une minute, puis réessayez.')"
    icone="hand-raised"
    ton="#B45309"
    :reessayer="true"
    :causes="[
        __('Trop d\'actions ou de tentatives de connexion ont été envoyées en quelques secondes.'),
        __('Plusieurs onglets ou plusieurs postes utilisent le même compte en même temps.'),
    ]"
    :conseils="[
        __('Attendez la fin du délai indiqué sans recharger la page.'),
        __('Puis cliquez sur « Réessayer ».'),
    ]"
/>
