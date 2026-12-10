@php
    $secondes = (int) ($exception->getHeaders()['Retry-After'] ?? 0);
    $attente = $secondes >= 120 ? __(':n minutes', ['n' => (int) ceil($secondes / 60)]) : ($secondes > 0 ? __(':n secondes', ['n' => $secondes]) : null);
@endphp
<x-erreur
    code="503"
    :titre="__('GEC est momentanément indisponible')"
    :message="$attente ? __('Une maintenance ou un redémarrage est en cours. Le service devrait revenir dans environ :attente. Vos courriers et vos données sont conservés.', ['attente' => $attente]) : __('Une maintenance ou un redémarrage est en cours. Vos courriers et vos données sont conservés.')"
    icone="wrench-screwdriver"
    ton="#465FFF"
    :reessayer="true"
    :conseils="[
        __('Patientez quelques minutes, puis cliquez sur « Réessayer ».'),
        __('Si le service reste indisponible plus d\'une heure, prévenez un administrateur.'),
    ]"
/>
