{{-- Affiche la zone du document : fond gris, page blanche centrée et barre d'état « Page X sur Y » en pied. --}}
@props([
    'id',
    'hauteur' => 'h-64', // classe Tailwind de hauteur du panneau compact ; ignorée si `grandir` est vrai
    'grandir' => false,   // true dans les modales "Agrandir" : occupe tout l'espace flex restant (flex-1 min-h-0)
])

@php
    // Écrit les classes en toutes lettres, car Tailwind ne voit pas une classe assemblée à l'exécution.
    $hauteurMax = match ($hauteur) {
        'h-74' => 'max-h-[26rem]',
        default => 'max-h-96',
    };
@endphp

{{-- Affiche des pages filigranées, masquées à l'impression, dont le texte n'est pas sélectionnable. --}}
<div
    data-document-protege
    x-on:apercu-charge="numPages = $event.detail.numPages; pageActuelle = $event.detail.pageActuelle; erreur = null"
    @class([
        'select-none overflow-hidden rounded-b-lg border border-t-0 border-[#e1e1e1] bg-[#f0f0f0] dark:border-zinc-700 dark:bg-zinc-800',
        'flex w-full flex-1 min-h-0 min-w-0 flex-col' => $grandir,
    ])
>
    {{-- Rend la zone toujours défilante, ce que presque toutes les instances faisaient déjà. --}}
    {{-- Reprend la hauteur de base pour un plafond plus généreux, au lieu d'une constante. --}}
    <div
        id="{{ $id }}-corps"
        @class([
            'flex w-full overflow-auto [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden',
            $hauteur => ! $grandir,
            $hauteurMax => ! $grandir,
            'flex-1 min-h-0' => $grandir,
        ])
        title="{{ __('Cliquer-glisser pour déplacer • Ctrl + molette pour zoomer') }}"
    >
        <p x-show="erreur" x-text="erreur" class="p-2 text-sm text-brand-danger"></p>
        <div id="{{ $id }}-conteneur" class="m-auto rounded-sm bg-white shadow-[0_0_0_1px_#e6e6e6]"></div>
    </div>

    <div x-show="numPages > 1" x-cloak class="flex shrink-0 items-center justify-center border-t border-[#e1e1e1] bg-[#f7f7f7] py-1 text-[13px] text-[#424242] dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400">
        {{ __('Page') }}&nbsp;<span x-text="pageActuelle"></span>&nbsp;{{ __('sur') }}&nbsp;<span x-text="numPages"></span>
    </div>
</div>
