{{-- Affiche le compte à rebours du traitement en direct dans le navigateur, avec un badge d'état. --}}
@props(['courrier', 'masquerTemps' => false])

@php
    $debutChrono = $courrier->chronoDebut();
    $finChrono = $courrier->chronoFin();
    $arretChrono = $courrier->chrono_arrete_le;
    // Évite un compte à rebours pour un courrier clôturé avant l'existence du chronomètre.
    $clotureSansArret = $arretChrono === null && in_array($courrier->statut, ['traite', 'archive', 'rejete'], true);
@endphp

@if ($finChrono && ! $clotureSansArret)
    {{-- Utilise un conteneur transparent pour la mise en page, qui porte l'état partagé. --}}
    <span
        x-data="chronometre"
        class="contents"
        {{-- Remplace l'élément quand le délai change ou à la clôture, pour repartir d'un nouveau compte à rebours. --}}
        wire:key="chrono-{{ $courrier->id }}-{{ $finChrono->getTimestampMs() }}-{{ $arretChrono?->getTimestampMs() }}"
        data-debut="{{ $debutChrono?->getTimestampMs() }}"
        data-fin="{{ $finChrono->getTimestampMs() }}"
        data-arret="{{ $arretChrono?->getTimestampMs() }}"
        data-maintenant="{{ now()->getTimestampMs() }}"
        data-label-restant="{{ __('Temps restant') }}"
        data-label-retard="{{ __('Dépassement') }}"
        data-label-traite="{{ __('Traité en') }}"
        {{-- Aligne le texte sur le calcul : le badge affiche le vrai dépassement. --}}
        data-label-traite-retard="{{ __('En retard de') }}"
        data-jour="{{ __('j') }}"
        data-echeance="{{ __('Échéance') }} {{ $finChrono->format('d/m/Y H:i') }}"
    >
        @unless ($masquerTemps)
            <span
                {{ $attributes->class('inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 font-mono text-xs font-medium tabular-nums') }}
                x-bind:class="{ ok: 'bg-brand-info-light text-brand-info-dark', risque: 'bg-brand-warning-light text-brand-warning-dark', retard: 'bg-brand-danger-light text-brand-danger-dark', fige: 'bg-brand-success-light text-brand-success-dark', fige_retard: 'bg-brand-danger-light text-brand-danger-dark' }[etat]"
                x-bind:title="libelle + ' - ' + $el.dataset.echeance"
            >
                <flux:icon.clock class="size-3" />
                <span x-text="(etat === 'retard' ? '+' : '') + affichage"></span>
            </span>
        @endunless
        <span
            x-show="etat === 'risque'"
            x-cloak
            x-bind:title="textes.echeance"
            class="inline-flex shrink-0 items-center rounded-full bg-brand-warning-light px-2 py-0.5 text-xs font-medium normal-case text-brand-warning-dark"
        >
            {{ __('Bientôt en retard') }}
        </span>
        <span
            x-show="etat === 'retard'"
            x-cloak
            x-bind:title="textes.echeance"
            class="inline-flex shrink-0 items-center rounded-full bg-brand-danger-light px-2 py-0.5 text-xs font-medium normal-case text-brand-danger-dark"
        >
            {{ __('En retard') }}
        </span>
    </span>
@endif
