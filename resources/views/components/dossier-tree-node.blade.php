@props(['noeud', 'dossierIdSelectionne', 'tousLesDossiers'])

{{-- Affiche récursivement un nœud de l'arborescence des dossiers de classement. --}}
@php
    $dossier = $noeud['dossier'];
    $total = $dossier->compterDocumentsDescendants($tousLesDossiers);
    $selectionne = $dossierIdSelectionne === $dossier->id;
    $aDesEnfants = count($noeud['enfants']) > 0;
    $classesLigne = 'flex flex-1 min-w-0 cursor-pointer items-center justify-between gap-2 rounded-md px-2 py-1.5 text-sm text-zinc-700 hover:bg-zinc-50 dark:text-zinc-300 dark:hover:bg-zinc-800/60'
        .($selectionne ? ' bg-brand-accent-pale font-medium text-brand-accent dark:bg-zinc-800' : '');
    $classesCompteur = 'shrink-0 rounded-full px-1.5 py-0.5 text-xs '
        .($selectionne ? 'bg-white text-brand-accent' : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800');
@endphp

@if ($aDesEnfants)
    <ui-disclosure {{ $attributes->class('group/dossier') }}>
        <div class="flex items-center gap-1">
            <button type="button" class="flex size-6 shrink-0 items-center justify-center text-zinc-400 hover:text-zinc-600">
                <flux:icon.chevron-down class="hidden size-3! group-data-open/dossier:block" />
                <flux:icon.chevron-right class="block size-3! group-data-open/dossier:hidden" />
            </button>
            <div wire:click="selectionnerDossier({{ $dossier->id }})" class="{{ $classesLigne }}">
                <span class="truncate">{{ $dossier->nom }}</span>
                <span class="{{ $classesCompteur }}">{{ $total }}</span>
            </div>
        </div>
        <div class="relative hidden space-y-[2px] ps-7 data-open:block">
            <div class="absolute inset-y-[3px] start-0 ms-3 w-px bg-zinc-200 dark:bg-zinc-700"></div>
            @foreach ($noeud['enfants'] as $enfant)
                <x-dossier-tree-node :noeud="$enfant" :dossier-id-selectionne="$dossierIdSelectionne" :tous-les-dossiers="$tousLesDossiers" wire:key="dossier-noeud-{{ $enfant['dossier']->id }}" />
            @endforeach
        </div>
    </ui-disclosure>
@else
    <div wire:click="selectionnerDossier({{ $dossier->id }})" class="{{ $classesLigne }} pl-8">
        <span class="truncate">{{ $dossier->nom }}</span>
        <span class="{{ $classesCompteur }}">{{ $total }}</span>
    </div>
@endif
