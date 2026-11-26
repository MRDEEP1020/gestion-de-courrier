{{-- Affiche la barre d'outils façon visionneuse de bureautique : ligne d'accent, bandeau du fichier et actions. --}}
@props([
    'variant' => 'panneau', // 'panneau' (panneau latéral compact) | 'modale' (grande vue "Agrandir")
    'nomFichier' => null,
    'numeroReference' => null,
    'agrandirEvenement' => null, // nom de modale à ouvrir (bouton d'agrandissement) - variant panneau
    'fermerModale' => null,      // variant modale uniquement (bouton de fermeture)
])

@php
    // Colore le badge selon l'extension réelle du fichier, presque toujours PDF, le bleu Word restant pour les anciens formats.
    $extension = strtolower(pathinfo($nomFichier ?? '', PATHINFO_EXTENSION));
    [$badgeLettre, $badgeCouleur, $badgeLibelle] = match ($extension) {
        'doc', 'docx' => ['W', '#2b7cd3', __('Word')],
        'jpg', 'jpeg', 'png' => ['I', '#6b7280', __('Image')],
        default => ['P', '#c7392a', __('PDF')],
    };
@endphp

<div class="overflow-hidden rounded-t-lg border border-[#e1e1e1] bg-white dark:border-zinc-700">
    <div class="h-[3px]" style="background-color: {{ $badgeCouleur }}"></div>

    <div class="flex items-center justify-between gap-2 px-3 py-2">
        <div class="flex min-w-0 items-center gap-2">
            <span class="flex size-6 shrink-0 items-center justify-center rounded-[3px] text-[11px] font-bold text-white" style="background-color: {{ $badgeCouleur }}">
                {{ $badgeLettre }}
            </span>
            <span class="shrink-0 text-[13.5px] font-semibold" style="color: {{ $badgeCouleur }}">{{ $badgeLibelle }}</span>
            <span class="truncate text-[13.5px] text-[#242424] dark:text-zinc-100">
                {{ $nomFichier ?: __('Document') }}@if ($numeroReference) <span class="text-[#616161] dark:text-zinc-400">- {{ $numeroReference }}</span>@endif
            </span>
        </div>

        <div class="flex shrink-0 items-center gap-0.5">
            <flux:button size="sm" variant="ghost" icon="minus" x-on:click="zoomOut()" :aria-label="__('Zoom -')" />
            <span class="w-10 text-center text-xs text-[#616161] dark:text-zinc-400" x-text="zoom + '%'"></span>
            <flux:button size="sm" variant="ghost" icon="plus" x-on:click="zoomIn()" :aria-label="__('Zoom +')" />

            {{-- Retire les boutons « Imprimer » et « Télécharger », un document scanné ne se consultant qu'en aperçu. --}}
            @if ($agrandirEvenement)
                <span class="mx-1 h-4 w-px bg-[#e1e1e1] dark:bg-zinc-700"></span>

                <flux:button size="sm" variant="ghost" icon="arrows-pointing-out" x-on:click="$dispatch('modal-show', { name: '{{ $agrandirEvenement }}' })" :aria-label="__('Voir en plein écran')" />
            @endif

            @if ($fermerModale)
                {{-- Ferme simplement la fenêtre englobante, sans nom, comme les autres fenêtres du projet. --}}
                <flux:modal.close>
                    <flux:button size="sm" variant="ghost" icon="x-mark" :aria-label="__('Fermer')" />
                </flux:modal.close>
            @endif
        </div>
    </div>

    @if ($variant === 'modale')
        <div x-show="numPages > 1" x-cloak class="flex items-center justify-center gap-3 border-t border-[#e1e1e1] bg-[#f7f7f7] px-4 py-1.5 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:button size="xs" variant="ghost" icon="chevron-left" x-on:click="pagePrecedente()" x-bind:disabled="pageActuelle <= 1" :aria-label="__('Page précédente')" />
            <span class="text-[13px] text-[#424242] dark:text-zinc-400">
                {{ __('Page') }} <span x-text="pageActuelle"></span> {{ __('sur') }} <span x-text="numPages"></span>
            </span>
            <flux:button size="xs" variant="ghost" icon="chevron-right" x-on:click="pageSuivante()" x-bind:disabled="pageActuelle >= numPages" :aria-label="__('Page suivante')" />
        </div>
    @else
        <div x-show="numPages > 1" x-cloak class="flex items-center justify-center gap-2 border-t border-[#e1e1e1] bg-[#f7f7f7] px-3 py-1 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:button size="xs" variant="ghost" icon="chevron-left" x-on:click="pagePrecedente()" x-bind:disabled="pageActuelle <= 1" :aria-label="__('Page précédente')" />
            <span class="text-xs text-[#424242] dark:text-zinc-400"><span x-text="pageActuelle"></span> / <span x-text="numPages"></span></span>
            <flux:button size="xs" variant="ghost" icon="chevron-right" x-on:click="pageSuivante()" x-bind:disabled="pageActuelle >= numPages" :aria-label="__('Page suivante')" />
        </div>
    @endif
</div>
