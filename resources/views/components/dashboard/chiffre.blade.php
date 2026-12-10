{{-- Carte de chiffre du modèle TailAdmin : icône encadrée, libellé, grand nombre et pastille à droite. --}}
{{-- Chaque chiffre a sa couleur pour se distinguer d'un coup d'œil ; le libellé et l'icône portent toujours le sens. --}}
@props(['icone', 'libelle', 'valeur', 'note' => null, 'href' => null, 'couleur' => 'bleu'])

@php
    // Écrit les classes en entier, pour que Tailwind les génère : [fond de la carte et bordure, boîte de l'icône].
    [$fond, $boite] = [
        'bleu' => ['from-blue-50 border-blue-200 dark:from-blue-500/10 dark:border-blue-500/30', 'bg-blue-600 text-white'],
        'ciel' => ['from-sky-50 border-sky-200 dark:from-sky-500/10 dark:border-sky-500/30', 'bg-sky-500 text-white'],
        'turquoise' => ['from-teal-50 border-teal-200 dark:from-teal-500/10 dark:border-teal-500/30', 'bg-teal-600 text-white'],
        'vert' => ['from-emerald-50 border-emerald-200 dark:from-emerald-500/10 dark:border-emerald-500/30', 'bg-emerald-600 text-white'],
        'ambre' => ['from-amber-50 border-amber-200 dark:from-amber-500/10 dark:border-amber-500/30', 'bg-amber-500 text-white'],
        'orange' => ['from-orange-50 border-orange-200 dark:from-orange-500/10 dark:border-orange-500/30', 'bg-orange-500 text-white'],
        'rouge' => ['from-red-50 border-red-200 dark:from-red-500/10 dark:border-red-500/30', 'bg-red-600 text-white'],
        'rose' => ['from-pink-50 border-pink-200 dark:from-pink-500/10 dark:border-pink-500/30', 'bg-pink-600 text-white'],
        'violet' => ['from-violet-50 border-violet-200 dark:from-violet-500/10 dark:border-violet-500/30', 'bg-violet-600 text-white'],
        'gris' => ['from-slate-100 border-slate-200 dark:from-slate-500/10 dark:border-slate-500/30', 'bg-slate-500 text-white'],
    ][$couleur];
    $balise = $href ? 'a' : 'div';
@endphp
<{{ $balise }} @if ($href) href="{{ $href }}" wire:navigate @endif
    {{ $attributes->class(['carte-chiffre block rounded-2xl border bg-white bg-linear-to-br to-white p-5 md:p-6 dark:bg-zinc-900 dark:to-zinc-900', $fond, 'transition hover:shadow-md' => $href]) }}>
    <div class="carte-chiffre-icone flex size-12 items-center justify-center rounded-xl {{ $boite }}">
        <flux:icon :icon="$icone" class="size-6" />
    </div>
    <div class="mt-5 flex flex-wrap items-end justify-between gap-2">
        <div class="min-w-0">
            <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $libelle }}</p>
            <div class="mt-2 text-2xl font-bold leading-tight text-zinc-800 dark:text-white/90">{{ $valeur }}</div>
        </div>
        {{ $slot }}
    </div>
    @if ($note)
        <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">{{ $note }}</p>
    @endif
</{{ $balise }}>
