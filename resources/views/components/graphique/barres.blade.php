{{-- Barres horizontales d'une seule série (libellés longs), valeur écrite au bout de chaque ligne. --}}
{{-- $donnees : [libellé => valeur]. $unite : suffixe éventuel (« j » pour des jours). --}}
@props(['donnees', 'unite' => ''])

@php
    $maximum = max(1, max($donnees));
    $ecrire = fn ($v) => $unite === '' ? (string) $v : rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',').' '.$unite;
@endphp
<ul class="space-y-3.5">
    @foreach ($donnees as $libelle => $valeur)
        <li class="group grid grid-cols-[minmax(0,10rem)_1fr_auto] items-center gap-3 text-sm" title="{{ $libelle }} : {{ $ecrire($valeur) }}">
            <span class="truncate text-zinc-600 dark:text-zinc-400">{{ $libelle }}</span>
            <div class="h-2 rounded-full bg-zinc-100 dark:bg-white/5">
                <div class="h-2 rounded-full bg-brand-accent transition group-hover:bg-brand-accent-medium" style="width: {{ $valeur > 0 ? max(2, round(100 * $valeur / $maximum, 2)) : 0 }}%"></div>
            </div>
            <span class="min-w-8 text-end font-semibold text-zinc-800 tabular-nums dark:text-white/90">{{ $ecrire($valeur) }}</span>
        </li>
    @endforeach
</ul>
