{{-- Squelette affiché pendant un changement de page (le menu reste visible), à la forme de la page demandée. --}}
{{-- 1. Une page déjà ouverte dans cet onglet : app.js montre son « empreinte » (sa vraie disposition, sans aucun texte). --}}
{{-- 2. Sinon : le squelette dessiné pour cette page (skeleton/dessines.blade.php), copié depuis le <template> ci-dessous. --}}
@php
    // Les squelettes dessinés ne changent qu'avec leurs fichiers : rendus une fois et gardés en cache, au lieu d'être
    // reconstruits et envoyés en éléments cachés avec chaque page (2026-12-03 : navigation 20 à 65 ms plus lente).
    $version = collect(glob(resource_path('views/components/skeleton/*.blade.php')))->map(fn ($f) => filemtime($f))->max();
    $dessines = \Illuminate\Support\Facades\Cache::store('file')->rememberForever(
        'squelettes-dessines:'.$version.':'.app()->getLocale(),
        fn () => view('components.skeleton.dessines')->render(),
    );
@endphp

<div id="squelette-page" class="squelette-page hidden" role="status" aria-live="polite" aria-hidden="true">
    {{-- Empreinte de la page déjà visitée, remplie par app.js. --}}
    <div class="empreinte-page hidden" data-empreinte></div>
    {{-- Squelette dessiné choisi, copié par app.js. --}}
    <div data-squelette-choisi></div>
    <span class="sr-only">{{ __('Chargement…') }}</span>
</div>
{{-- Modèles inertes : ni affichés ni mis en page tant qu'app.js n'en copie pas un. --}}
<template id="squelettes-dessines">{!! $dessines !!}</template>
