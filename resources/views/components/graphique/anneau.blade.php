{{-- Anneau de répartition : au plus huit parts (le reste dans « Autres »), légende chiffrée à côté. --}}
{{-- $donnees : [libellé => nombre]. Les couleurs suivent l'ordre fixe --graphe-1 à --graphe-8. --}}
@props(['donnees'])

@php
    $parts = collect($donnees)->sortDesc();
    if ($parts->count() > 8) {
        $parts = $parts->take(7)->put(__('Autres'), $parts->slice(7)->sum());
    }
    $somme = max(1, $parts->sum());
    $cumul = 0;
    // Laisse un petit vide entre les parts, sauf quand il n'y en a qu'une.
    $vide = $parts->count() > 1 ? 0.8 : 0;
@endphp
<div class="flex flex-wrap items-center gap-6">
    <div class="relative size-44 shrink-0">
        <svg viewBox="0 0 42 42" class="size-full -rotate-90" role="img" aria-label="{{ __('Répartition') }}">
            @foreach ($parts as $libelle => $nombre)
                @php
                    $longueur = 100 * $nombre / $somme;
                @endphp
                <circle cx="21" cy="21" r="15.9155" fill="none" stroke-width="5" class="transition-[stroke-width] hover:[stroke-width:6]"
                    style="stroke: var(--graphe-{{ $loop->iteration }})"
                    stroke-dasharray="{{ round(max(0.2, $longueur - $vide), 3) }} {{ round(100 - max(0.2, $longueur - $vide), 3) }}"
                    stroke-dashoffset="{{ round(-$cumul, 3) }}">
                    <title>{{ $libelle }} : {{ $nombre }} ({{ round($longueur) }} %)</title>
                </circle>
                @php
                    $cumul += $longueur;
                @endphp
            @endforeach
        </svg>
        <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
            <span class="text-2xl font-bold text-zinc-800 dark:text-white/90">{{ $parts->sum() }}</span>
            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('au total') }}</span>
        </div>
    </div>
    <ul class="min-w-52 flex-1 space-y-2.5 text-sm">
        @foreach ($parts as $libelle => $nombre)
            <li class="flex items-center justify-between gap-3">
                <span class="flex min-w-0 items-center gap-2">
                    <span class="size-2.5 shrink-0 rounded-full" style="background: var(--graphe-{{ $loop->iteration }})"></span>
                    <span class="truncate text-zinc-600 dark:text-zinc-400" title="{{ $libelle }}">{{ $libelle }}</span>
                </span>
                <span class="whitespace-nowrap font-semibold text-zinc-800 tabular-nums dark:text-white/90">{{ $nombre }} <span class="font-normal text-zinc-500">· {{ round(100 * $nombre / $somme) }} %</span></span>
            </li>
        @endforeach
    </ul>
</div>
